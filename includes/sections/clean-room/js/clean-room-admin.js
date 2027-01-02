/**
 * Clean Room admin — the settings save, the protocol editor, the layout
 * editor, the alias list, the box-rates editor, the Stays-tab edits
 * (counts, dates, a move with an optional reason, the fields incl. the
 * check-in date), the Events-tab Undo, the Coming Soon release button,
 * the order editor (lines, species suggestions, Save with the recomputed
 * figures, Check in, Delete, the import-fees suggestion; the Boxes card,
 * which adds the lines' percents of a box up per box number as they are
 * typed, the "suggested N%" chips from the remembered box shares and the
 * "How full" line), the Species tab (inline edit, add, delete, the
 * product link), Settings → Sizes and Box shares, the "suggested" fill of
 * the sale-date pickers (order page, product page), and the "Identify… /
 * Correct the fish…" panel under a stay (Stays tab) or an order line (the
 * real fish from the species search, its size, or still unknown), with
 * the "??" box of an order line, and the Board's card lines, which open
 * to their groups on a click or a tap, and Species → "Fish with no
 * product yet" (link a fish to a product, start a draft product).
 *
 * The server renders every row; this file posts and fills in. The pure
 * helpers are exported for the node test; the rest needs jQuery and the
 * page. The box helpers mirror the PHP exactly — boxPct() / boxNo() /
 * boxState() / boxSummary() are Costing::box_pct_in() / box_no_in() /
 * box_state() / box_summary(), boxSummaryRows() / boxTotalText() are
 * Admin_Workbook's, findShare() / suggestPct() / suggestFor() /
 * howFull() and their texts are Box_Shares' — and both sides are tested
 * against tests/fixtures/box-maths.json. unknownName() is
 * Identify::unknown_name(): "??" and what the fish looks like.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

/* global jQuery, module, require */
(function (root, $) {
	'use strict';

	/* The plugin's dates (admin/js/fishotel-dates.js): a script dependency on the page, required in node. */
	var dates = root.fhDates || (typeof require === 'function' ? require('../../../../admin/js/fishotel-dates.js') : null);

	/**
	 * What the pop-up calendar of a Stays row asks (pure) — it replaced
	 * the two typed "YYYY-MM-DD" questions. "clear" is the Cleared… button,
	 * "ready" the Sale date… button. The dates it is given and the value
	 * it opens with are the stored YYYY-MM-DD; only the words a person
	 * reads carry a US date (11-27-26).
	 *
	 * Cleared…: opens with the group's cleared date, else today; the
	 * latest day is today (a group is not cleared in the future); its "no
	 * date" button is "Not cleared" — what an empty answer meant: the
	 * cleared date is removed.
	 * Sale date…: opens with what the button carries (the group's own
	 * date; nothing when its batch has a date; else the suggestion); its
	 * "no date" button is "Use the batch date (…)" — or "No date" when
	 * the batch has none — what an empty answer meant: no own date.
	 *
	 * @param {string} op    'clear' or 'ready'.
	 * @param {Object} data  { name, cleared, value, batch, today, min, max }.
	 * @param {Object} words The page's i18n.
	 * @return {{title: string, help: string, value: string, min: string, max: string, clear: string}|null}
	 */
	function stayDateAsk(op, data, words) {
		data = data || {};
		words = words || {};
		var us = dates ? dates.us : function (ymd) { return String(ymd || ''); };
		var isYmd = dates ? dates.isYmd : function () { return false; };
		var name = String(data.name || '').replace(/^\s+|\s+$/g, '');
		function titled(text) {
			return name ? text + ' — ' + name : text;
		}
		if (op === 'clear') {
			return {
				title: titled(words.clearedTitle || 'Finished QT on'),
				help: words.clearedHelp || 'The day this group finished QT (moved out of the Spa into a Clean Room tank). "Still in QT" removes the date.',
				value: isYmd(data.cleared) ? data.cleared : (isYmd(data.today) ? data.today : ''),
				min: isYmd(data.min) ? data.min : '',
				max: isYmd(data.today) ? data.today : '',
				clear: words.clearedNone || 'Still in QT'
			};
		}
		if (op === 'ready') {
			var batch = isYmd(data.batch) ? data.batch : '';
			return {
				title: titled(words.saleTitle || 'Ready to ship on'),
				help: batch
					? (words.saleHelpBatch || 'Pick this group\'s own Ready to ship day, or use its fish order\'s date (%s).').replace('%s', us(batch))
					: (words.saleHelpNone || 'Pick this group\'s own Ready to ship day, or "No date" for none — its fish order has no date yet.'),
				value: isYmd(data.value) ? data.value : '',
				min: isYmd(data.min) ? data.min : '',
				max: isYmd(data.max) ? data.max : '',
				clear: batch
					? (words.saleUseBatch || 'Use the fish order\'s date (%s)').replace('%s', us(batch))
					: (words.saleNone || 'No date')
			};
		}
		return null;
	}

	/**
	 * What the Move… box posts (pure), or what is wrong with what was typed.
	 * Two whole numbers; "how many" is asked, and sent, only for a group of
	 * more than one fish. `seen_live` / `seen_tank` are what the box showed:
	 * the server writes nothing when the group has changed since.
	 *
	 * @param {Object} group The group as the box shows it: stay, live, tank (0 = in no tank).
	 * @param {Object} typed tank, qty, why.
	 * @param {Object} words The page's i18n.
	 * @return {{error: string, field: string, fields: Object|null}} field: 'tank' or 'qty', where the cursor goes.
	 */
	function moveFields(group, typed, words) {
		var w = words || {};
		function whole(value) {
			var text = String(value === undefined || value === null ? '' : value).replace(/^\s+|\s+$/g, '');
			return /^\d{1,6}$/.test(text) ? parseInt(text, 10) : 0;
		}
		function wrong(error, field) {
			return { error: error, field: field, fields: null };
		}
		var tank = whole(typed.tank);
		if (tank < 1) {
			return wrong(w.whichTank || 'Which tank? Type its number.', 'tank');
		}
		if (tank === group.tank) {
			return wrong(w.sameTank || 'The group is already in that tank.', 'tank');
		}
		var fields = { op: 'move', stay_id: group.stay, to_tank: tank, reason: String(typed.why || ''), seen_live: group.live, seen_tank: group.tank };
		if (group.live > 1) {
			fields.qty = whole(typed.qty);
			if (fields.qty < 1 || fields.qty > group.live) {
				return wrong((w.howManyOf || 'How many? 1 to %d.').replace('%d', String(group.live)), 'qty');
			}
		}
		return { error: '', field: '', fields: fields };
	}

	/**
	 * What the Fish groups tab's bulk "Set" posts (pure): the ticked group
	 * ids once each (whole numbers above 0 only) and the day as the server
	 * stores it (YYYY-MM-DD, from the native date input). null when nothing
	 * is ticked, no day is picked or more groups are ticked than one press
	 * may set (the server's Admin::BULK_MAX): nothing is posted then.
	 *
	 * @param {Array}  ids   The ticked boxes' values.
	 * @param {string} ymd   The date input's value.
	 * @param {string} nonce The page's nonce.
	 * @param {number} max   The most groups one press may set (0 / none = no limit here).
	 * @return {Object|null}
	 */
	function bulkReadyFields(ids, ymd, nonce, max) {
		var seen = {};
		var out = [];
		(ids || []).forEach(function (raw) {
			var text = String(raw);
			if (!/^\d+$/.test(text)) {
				return;
			}
			var id = parseInt(text, 10);
			if (id > 0 && !seen[id]) {
				seen[id] = true;
				out.push(id);
			}
		});
		var day = String(ymd || '');
		max = parseInt(max, 10) || 0;
		if (!out.length || !/^\d{4}-\d{2}-\d{2}$/.test(day) || (max > 0 && out.length > max)) {
			return null;
		}
		return { action: 'fishotel_cleanroom_stays_ready', nonce: nonce, stay_ids: out, date: day };
	}

	/**
	 * "3 ticked" beside "Tick all shown" (pure); '' when none is; over the
	 * most one press may set, says so (Set stays off then).
	 *
	 * @param {number} n     Ticked groups.
	 * @param {Object} words The page's i18n (ticked: "%d ticked", tooMany: "%1$d ticked — at most %2$d at a time").
	 * @param {number} max   The most groups one press may set (0 / none = no limit here).
	 * @return {string}
	 */
	function bulkCountText(n, words, max) {
		n = parseInt(n, 10) || 0;
		max = parseInt(max, 10) || 0;
		if (n <= 0) {
			return '';
		}
		if (max > 0 && n > max) {
			return ((words && words.tooMany) || '%1$d ticked — at most %2$d at a time').replace('%1$d', String(n)).replace('%2$d', String(max));
		}
		return ((words && words.ticked) || '%d ticked').replace('%d', String(n));
	}

	/**
	 * Renumber the prefix[n][…] names of a table so the posted array is
	 * dense after rows were removed (or a template row's __i__ was added).
	 *
	 * @param {string[]} names  The input names in row order.
	 * @param {number}   row    The row index to stamp.
	 * @param {string}   prefix The array name (default 'steps').
	 * @return {string[]}
	 */
	function renumber(names, row, prefix) {
		var p = prefix || 'steps';
		var re = new RegExp('^' + p.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\[(\\d+|__i__)\\]');
		return (names || []).map(function (name) {
			return String(name).replace(re, p + '[' + row + ']');
		});
	}

	/**
	 * What "days after …" offers in one row of a schedule editor (pure,
	 * 0.46.41): the named steps above it, by their place in the list, and
	 * the one it follows chosen — found by the row itself (uid), so a step
	 * renamed or moved up keeps it. A followed row that is gone, or has no
	 * name any more, is never replaced by another: the choice says so, and
	 * the server refuses it in words.
	 *
	 * @param {Object[]} rows   {uid, label}, in order.
	 * @param {number}   at     The row's place.
	 * @param {string}   target The uid of the row it follows ('' = none chosen yet).
	 * @param {Object}   words  choose, gone.
	 * @return {{options: Object[], value: string}} options: {value, text}.
	 */
	function followOptions(rows, at, target, words) {
		var w = words || {};
		var out = [];
		var value = '';
		(rows || []).slice(0, at).forEach(function (row, i) {
			var label = String(row.label || '').replace(/^\s+|\s+$/g, '');
			if (label === '') {
				return;
			}
			out.push({ value: String(i), text: label });
			if (target && row.uid === target) {
				value = String(i);
			}
		});
		if (target && value === '') {
			value = 'gone';
			out.unshift({ value: 'gone', text: w.stepGone || 'gone — choose one' });
		} else if (!target) {
			out.unshift({ value: '', text: w.stepChoose || 'choose a step' });
		}
		return { options: out, value: value };
	}

	/**
	 * Until, when the way a step's day is given changes (pure, 0.46.41): by
	 * a day number it is the last day number, by a rule the days in all, so
	 * the same stretch is another number. Day 8 with 3 days in all is Until
	 * 10. A last day before the day itself says nothing: empty. What is no
	 * whole number stays as typed.
	 *
	 * @param {string} was   day|weekday|after, as it was.
	 * @param {string} now   …and as it is chosen.
	 * @param {*}      day   The day number (of a rule: the latest it gives).
	 * @param {*}      until What Until holds.
	 * @return {string}
	 */
	function untilFor(was, now, day, until) {
		var text = String(until === null || typeof until === 'undefined' ? '' : until).replace(/^\s+|\s+$/g, '');
		var from = parseInt(day, 10) || 1;
		if ((was === 'day') === (now === 'day') || !/^\d+$/.test(text)) {
			return text;
		}
		if (now === 'day') {
			return String(Math.min(120, from + parseInt(text, 10) - 1));
		}
		return parseInt(text, 10) >= from ? String(parseInt(text, 10) - from + 1) : '';
	}

	/**
	 * The import & re-ox fees a box count suggests: boxes × (per box +
	 * re-ox) for the supplier / origin (case-insensitive; a rate with no
	 * origin stands for every origin of the supplier), or null when no
	 * rate is known or there is no box count. Mirrors
	 * Settings::suggest_import_fees().
	 *
	 * @param {Object[]} rates    {supplier, origin, per_box, reox}.
	 * @param {string}   supplier Supplier.
	 * @param {string}   origin   Origin.
	 * @param {*}        boxes    Boxes.
	 * @return {number|null}
	 */
	function suggestImportFees(rates, supplier, origin, boxes) {
		var s = String(supplier || '').trim().toLowerCase();
		var o = String(origin || '').trim().toLowerCase();
		var n = parseInt(boxes, 10);
		if (!(n > 0)) {
			return null;
		}
		var exact = null;
		var fallback = null;
		(rates || []).forEach(function (rate) {
			if (!rate || String(rate.supplier || '').trim().toLowerCase() !== s) {
				return;
			}
			var ro = String(rate.origin || '').trim().toLowerCase();
			if (ro === o && !exact) {
				exact = rate;
			} else if (ro === '' && !fallback) {
				fallback = rate;
			}
		});
		var rate = exact || fallback;
		if (!rate) {
			return null;
		}
		var total = n * ((parseFloat(rate.per_box) || 0) + (parseFloat(rate.reox) || 0));
		return Math.round(total * 100) / 100;
	}

	/* ---------------------------------------------------------------- */
	/*  Percent of a box (mirrors Costing / Admin_Workbook / Box_Shares)  */
	/* ---------------------------------------------------------------- */

	var BOX_PCT_MAX = 400;
	var BOX_NO_MAX = 999;
	var BOX_FULL_MIN = 90;
	var BOX_FULL_MAX = 110;
	var NUMERIC = /^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/i;

	/* The English templates; the page passes the translated table (cfg.i18n.box). */
	var BOX_STRINGS = {
		box: 'Box %1$s · %2$s%% · %3$s',
		unboxed: 'no box number · %1$s%% · lines: %2$d',
		under: 'under',
		full: 'about full',
		over: 'over',
		none: 'No line has a percent yet: every line uses its per-box count.',
		total: 'Boxes by the percents: %1$s · Boxes field: not set',
		totalField: 'Boxes by the percents: %1$s · Boxes field: %2$s',
		missing: 'received lines without a %%: %1$d (still on their per-box count)',
		suggest1: 'suggested %1$s%% (from %2$d order)',
		suggestN: 'suggested %1$s%% (from %2$d orders)',
		howNone: 'How full: nothing to add up yet — no line has an ordered count.',
		howNothing: 'How full: nothing is remembered for this supplier and origin yet · lines with no remembered share yet: %1$d',
		howFull: 'How full: boxes for the ordered counts: about %1$s · lines with a remembered share or a typed %%: %2$d · lines with no remembered share yet: %3$d'
	};

	function strings(table) {
		var out = {};
		Object.keys(BOX_STRINGS).forEach(function (key) {
			out[key] = table && typeof table[key] === 'string' && table[key] ? table[key] : BOX_STRINGS[key];
		});
		return out;
	}

	/**
	 * sprintf for the templates above: %s / %d, %1$s / %2$d, %%.
	 *
	 * @param {string} template Template.
	 * @return {string}
	 */
	function fmt(template) {
		var args = Array.prototype.slice.call(arguments, 1);
		var next = 0;
		return String(template || '').replace(/%(?:(\d+)\$)?([sd%])/g, function (match, pos, type) {
			if (type === '%') {
				return '%';
			}
			var value = args[pos ? parseInt(pos, 10) - 1 : next++];
			if (typeof value === 'undefined' || value === null) {
				return '';
			}
			return type === 'd' ? String(parseInt(value, 10) || 0) : String(value);
		});
	}

	/**
	 * A number without trailing zeros, to two decimals (Costing::num()).
	 * Only ever given a whole number of hundredths, so it rounds as PHP does.
	 *
	 * @param {number} value Value.
	 * @return {string}
	 */
	function num(value) {
		var n = Number(value);
		if (value === null || typeof value === 'undefined' || !isFinite(n)) {
			return '';
		}
		var text = (Math.round(n * 100) / 100).toFixed(2);
		text = text.replace(/0+$/, '').replace(/\.$/, '');
		return text === '' || text === '-0' ? '0' : text;
	}

	/**
	 * A typed percent of a box: above 0 and at most 400, in whole
	 * hundredths — else null (Costing::box_pct_in()).
	 *
	 * @param {*} value Raw.
	 * @return {number|null}
	 */
	function boxPct(value) {
		if (value === null || typeof value === 'undefined' || typeof value === 'boolean') {
			return null;
		}
		var text = String(value).replace(/[% ]/g, '').replace(/^\s+|\s+$/g, '');
		if (text === '' || !NUMERIC.test(text)) {
			return null;
		}
		var n = parseFloat(text);
		if (!isFinite(n) || n <= 0 || n > BOX_PCT_MAX + 1) {
			return null;
		}
		var hundredths = Math.round(n * 100);
		if (hundredths < 1 || hundredths > BOX_PCT_MAX * 100) {
			return null;
		}
		return hundredths / 100;
	}

	/**
	 * A typed box number: a whole number from 1 to 999, else null
	 * (Costing::box_no_in()).
	 *
	 * @param {*} value Raw.
	 * @return {number|null}
	 */
	function boxNo(value) {
		if (value === null || typeof value === 'undefined' || typeof value === 'boolean') {
			return null;
		}
		var text = String(value).replace(/^\s+|\s+$/g, '');
		if (!/^\d{1,4}$/.test(text)) {
			return null;
		}
		var n = parseInt(text, 10);
		return n < 1 || n > BOX_NO_MAX ? null : n;
	}

	/**
	 * under / full (about full: 90 to 110) / over (Costing::box_state()).
	 *
	 * @param {number} pct The sum of a box's percents.
	 * @return {string}
	 */
	function boxState(pct) {
		var hundredths = Math.round(Number(pct) * 100);
		if (hundredths < BOX_FULL_MIN * 100) {
			return 'under';
		}
		return hundredths > BOX_FULL_MAX * 100 ? 'over' : 'full';
	}

	/**
	 * The percents added up per box number, the lines without a box
	 * number together, the boxes they add up to beside the order's Boxes
	 * field, and how many received lines still have no percent
	 * (Costing::box_summary()).
	 *
	 * @param {Object[]} lines {box_no, box_pct, qty_received}.
	 * @param {*}        boxes The order's Boxes field.
	 * @return {Object}
	 */
	function boxSummary(lines, boxes) {
		var byBox = {};
		var unboxed = 0;
		var unboxedN = 0;
		var total = 0;
		var count = 0;
		var missing = 0;
		(lines || []).forEach(function (line) {
			var pct = line && typeof line === 'object' ? boxPct(line.box_pct) : null;
			if (pct === null) {
				var received = line && typeof line === 'object' ? line.qty_received : null;
				if ((typeof received === 'number' || typeof received === 'string') && (parseInt(received, 10) || 0) >= 1) {
					missing++;
				}
				return;
			}
			var hundredths = Math.round(pct * 100);
			total += hundredths;
			count++;
			var number = boxNo(line.box_no);
			if (number === null) {
				unboxed += hundredths;
				unboxedN++;
				return;
			}
			if (!byBox[number]) {
				byBox[number] = [0, 0];
			}
			byBox[number][0] += hundredths;
			byBox[number][1]++;
		});

		var out = Object.keys(byBox).map(function (key) { return parseInt(key, 10); }).sort(function (a, b) { return a - b; }).map(function (number) {
			return { box_no: number, pct: byBox[number][0] / 100, lines: byBox[number][1], state: boxState(byBox[number][0] / 100) };
		});

		var orderBoxes = null;
		if (boxes !== null && typeof boxes !== 'undefined' && typeof boxes !== 'boolean' && typeof boxes !== 'object') {
			var text = String(boxes).replace(/^\s+|\s+$/g, '');
			if (text !== '' && NUMERIC.test(text)) {
				orderBoxes = Math.max(0, Math.trunc(parseFloat(text)));
			}
		}

		return {
			boxes: out,
			unboxed: { pct: unboxed / 100, lines: unboxedN },
			lines: count,
			pct_total: total / 100,
			boxes_total: total / 10000,
			order_boxes: orderBoxes,
			missing: count > 0 ? missing : 0
		};
	}

	/**
	 * The Boxes card's chips (Admin_Workbook::box_summary_rows()).
	 *
	 * @param {Object} summary boxSummary().
	 * @param {Object} table   The translated strings (optional).
	 * @return {Object[]} {state, text}.
	 */
	function boxSummaryRows(summary, table) {
		var s = strings(table);
		var rows = ((summary && summary.boxes) || []).map(function (box) {
			var state = ['under', 'full', 'over'].indexOf(box.state) !== -1 ? box.state : 'under';
			return { state: state, text: fmt(s.box, String(parseInt(box.box_no, 10) || 0), num(box.pct), s[state]) };
		});
		if (summary && summary.unboxed && summary.unboxed.lines > 0) {
			rows.push({ state: 'unboxed', text: fmt(s.unboxed, num(summary.unboxed.pct), summary.unboxed.lines) });
		}
		return rows;
	}

	/**
	 * The Boxes card's total (Admin_Workbook::box_total_text()).
	 *
	 * @param {Object} summary boxSummary().
	 * @param {Object} table   The translated strings (optional).
	 * @return {string}
	 */
	function boxTotalText(summary, table) {
		var s = strings(table);
		if (!summary || !(summary.lines > 0)) {
			return s.none;
		}
		var boxes = num(Math.round(summary.pct_total) / 100);
		var text = summary.order_boxes === null || typeof summary.order_boxes === 'undefined' ? fmt(s.total, boxes) : fmt(s.totalField, boxes, String(summary.order_boxes));
		var missing = parseInt(summary.missing, 10) || 0;
		return missing > 0 ? text + ' · ' + fmt(s.missing, missing) : text;
	}

	/* A name as the PHP keys it (Species::key()): spaces collapsed, trimmed, ASCII lower-cased. */
	function nameKeyOf(name) {
		var text = String(name === null || typeof name === 'undefined' ? '' : name).replace(/[ \t\n\r\f\v]+/g, ' ').replace(/^[ \t\n\r\0\x0B]+|[ \t\n\r\0\x0B]+$/g, '');
		text = text.replace(/[A-Z]/g, function (c) { return c.toLowerCase(); });
		return text === '' ? '' : 'n:' + text.substring(0, 120);
	}

	function fishKeyOf(line) {
		var id = parseInt(line && line.species_id, 10) || 0;
		return id > 0 ? 's:' + id : nameKeyOf(line && line.species);
	}

	function sizeKeyOf(line) {
		var size = line && line.size_slug;
		return size === null || typeof size === 'undefined' ? '' : String(size).replace(/^\s+|\s+$/g, '');
	}

	function qty(value) {
		return Math.max(0, parseInt(value, 10) || 0);
	}

	/**
	 * The remembered share of a line among its location's shares: the fish
	 * by its species list id first, then by its name, then the share kept
	 * under an id for a fish of that name (picked from the species list
	 * then, typed now) — with the same size (Box_Shares::find()).
	 *
	 * @param {Object[]} shares {fish_key, name_key, size_slug, pct_per_fish, order_count}.
	 * @param {Object}   line   {species_id, species, size_slug}.
	 * @return {Object|null}
	 */
	function findShare(shares, line) {
		var size = sizeKeyOf(line);
		var name = nameKeyOf(line && line.species);
		var keys = [fishKeyOf(line), name].filter(function (key, i, all) { return key !== '' && all.indexOf(key) === i; });
		var share;
		var i;
		for (var k = 0; k < keys.length; k++) {
			for (i = 0; i < (shares || []).length; i++) {
				share = shares[i];
				if (share && String(share.fish_key || '') === keys[k] && String(share.size_slug || '') === size) {
					return share;
				}
			}
		}
		if (name !== '') {
			for (i = 0; i < (shares || []).length; i++) {
				share = shares[i];
				if (share && typeof share.name_key === 'string' && share.name_key === name && String(share.size_slug || '') === size) {
					return share;
				}
			}
		}
		return null;
	}

	/**
	 * The percent a share suggests for a line: per fish × the received
	 * count, or × the ordered count while nothing is received
	 * (Box_Shares::suggest()).
	 *
	 * @param {Object|null} share {pct_per_fish, order_count}.
	 * @param {Object}      line  {qty_received, qty_ordered}.
	 * @return {{pct: number, orders: number, count: number}|null}
	 */
	function suggestPct(share, line) {
		if (!share || typeof share !== 'object') {
			return null;
		}
		var received = parseInt(line && line.qty_received, 10) || 0;
		var count = received > 0 ? received : qty(line && line.qty_ordered);
		var perFish = parseFloat(share.pct_per_fish) || 0;
		if (count < 1 || perFish <= 0) {
			return null;
		}
		var hundredths = Math.min(BOX_PCT_MAX * 100, Math.round(perFish * count * 100));
		if (hundredths < 1) {
			return null;
		}
		return { pct: hundredths / 100, orders: Math.max(0, parseInt(share.order_count, 10) || 0), count: count };
	}

	/**
	 * The suggestion of a line that has no percent yet
	 * (Box_Shares::suggest_for()).
	 *
	 * @param {Object[]} shares The location's shares.
	 * @param {Object}   line   The line.
	 * @return {Object|null}
	 */
	function suggestFor(shares, line) {
		if (boxPct(line && line.box_pct) !== null) {
			return null;
		}
		return suggestPct(findShare(shares, line), line || {});
	}

	/**
	 * "suggested 12.5% (from 3 orders)" (Box_Shares::suggest_text()).
	 *
	 * @param {Object} suggestion suggestPct().
	 * @param {Object} table      The translated strings (optional).
	 * @return {string}
	 */
	function suggestText(suggestion, table) {
		var s = strings(table);
		var orders = parseInt(suggestion && suggestion.orders, 10) || 0;
		return fmt(orders === 1 ? s.suggest1 : s.suggestN, num(suggestion ? suggestion.pct : 0) || '0', orders);
	}

	/**
	 * How full the boxes of an order that has not arrived would be: the
	 * typed percents, else the remembered share × the ordered count
	 * (Box_Shares::how_full()).
	 *
	 * @param {Object[]} lines  {qty_ordered, box_pct, species_id, species, size_slug}.
	 * @param {Object[]} shares The location's shares.
	 * @return {Object}
	 */
	function howFull(lines, shares) {
		var sum = 0;
		var known = 0;
		var typed = 0;
		var unknown = 0;
		(lines || []).forEach(function (line) {
			if (!line || typeof line !== 'object') {
				return;
			}
			var ordered = qty(line.qty_ordered);
			if (ordered < 1) {
				return;
			}
			var pct = boxPct(line.box_pct);
			if (pct !== null) {
				sum += Math.round(pct * 100);
				typed++;
				return;
			}
			var share = findShare(shares, line);
			var perFish = share ? parseFloat(share.pct_per_fish) || 0 : 0;
			if (perFish <= 0) {
				unknown++;
				return;
			}
			sum += Math.round(perFish * ordered * 100);
			known++;
		});
		return { pct: sum / 100, boxes: sum / 10000, known: known, typed: typed, unknown: unknown, lines: known + typed + unknown };
	}

	/**
	 * The "How full" line (Box_Shares::how_full_text()).
	 *
	 * @param {Object} full  howFull().
	 * @param {Object} table The translated strings (optional).
	 * @return {string}
	 */
	function howFullText(full, table) {
		var s = strings(table);
		var unknown = parseInt(full && full.unknown, 10) || 0;
		var withShare = (parseInt(full && full.known, 10) || 0) + (parseInt(full && full.typed, 10) || 0);
		if (withShare === 0 && unknown === 0) {
			return s.howNone;
		}
		if (withShare === 0) {
			return fmt(s.howNothing, unknown);
		}
		return fmt(s.howFull, num(Math.round(Number(full.pct) || 0) / 100) || '0', withShare, unknown);
	}

	/**
	 * The name of an unknown fish: "??", or "?? " + what it looks like; a
	 * mark that is already there is not doubled (Identify::unknown_name()).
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
	 * A name without the mark of an unknown fish ("?? small wrasse" →
	 * "small wrasse") — what the "??" box leaves when it is unticked.
	 *
	 * @param {*} name A name.
	 * @return {string}
	 */
	function knownName(name) {
		return String(name === null || typeof name === 'undefined' ? '' : name).replace(/^[? ]+/, '').replace(/^ +| +$/g, '');
	}

	/**
	 * A text without half a character in it. Half an emoji (a lone
	 * surrogate — the other half was cut off by a field's length limit or
	 * a paste) is written by JSON as "\\ud83d", which PHP cannot read
	 * back: the whole lines_json would be refused. It becomes the
	 * replacement character instead.
	 *
	 * @param {*} value A field's value.
	 * @return {string}
	 */
	function wellFormed(value) {
		return String(value === null || typeof value === 'undefined' ? '' : value)
			.replace(/[\uD800-\uDBFF](?![\uDC00-\uDFFF])/g, '\uFFFD')
			.replace(/(^|[^\uD800-\uDBFF])[\uDC00-\uDFFF]/g, '$1\uFFFD');
	}

	/**
	 * What the fish order page shows after a Save (pure). A Save that gave
	 * the order's supplier to its groups (reply.lasting) keeps its whole
	 * message as a notice under the tabs, until the page is left or saved
	 * again; beside Save it then says only "Fish order saved.". Any other
	 * Save says its message beside Save, as before.
	 *
	 * @param {Object} reply  The save's reply data (message, saved, lasting).
	 * @param {string} fallback Words when the reply has none.
	 * @return {{status: string, lasting: string}}
	 */
	function saveReply(reply, fallback) {
		var d = reply || {};
		var message = String(d.message || fallback || '');
		if (d.lasting && message) {
			return { status: String(d.saved || fallback || ''), lasting: message };
		}
		return { status: message, lasting: '' };
	}

	/**
	 * The order form's fields with its line rows packed into ONE field,
	 * lines_json. An order of 150 fish is some 2,500 form fields — more
	 * than PHP reads by default (max_input_vars) — and a save that lost
	 * its last lines would delete them; one JSON field cannot be cut
	 * short. Admin_Workbook::unpack_lines() turns it back into rows.
	 *
	 * @param {Object[]} fields serializeArray(): {name, value}.
	 * @return {Object[]} The other fields, then {name: 'lines_json', value}.
	 */
	function packLines(fields) {
		var rows = {};
		var order = [];
		var out = [];
		(fields || []).forEach(function (field) {
			var m = /^lines\[([^\]]+)\]\[([^\]]+)\]$/.exec(String(field.name));
			if (!m) {
				out.push(field);
				return;
			}
			if (!Object.prototype.hasOwnProperty.call(rows, m[1])) {
				rows[m[1]] = {};
				order.push(m[1]);
			}
			rows[m[1]][m[2]] = wellFormed(field.value);
		});
		// By the row's number, not by where it stands on the page: the lines that did not come are SHOWN
		// at the bottom (0.46.38.1), and the order a Save posts is the line order — the numbers never move.
		order.sort(function (a, b) {
			var na = /^\d+$/.test(a) ? parseInt(a, 10) : Infinity;
			var nb = /^\d+$/.test(b) ? parseInt(b, 10) : Infinity;
			return na === nb ? 0 : (na < nb ? -1 : 1);
		});
		out.push({ name: 'lines_json', value: JSON.stringify(order.map(function (key) { return rows[key]; })) });
		return out;
	}

	/**
	 * The rows of the order form in LINE order (pure, 0.46.38.1): by the
	 * number in their field names (lines[N][…]), a row not numbered yet (a
	 * line just added, "__i__") after the others in the order given. What
	 * the page renumbers and what a Save's answer is matched to — never
	 * where a row is shown.
	 *
	 * @param {Object[]} rows {key: the number in its names, or '' / '__i__'}, as shown.
	 * @return {number[]} Indexes into rows.
	 */
	function postOrder(rows) {
		return (rows || []).map(function (row, i) {
			var key = String(row && row.key !== null && typeof row.key !== 'undefined' ? row.key : '');
			return { i: i, n: /^\d+$/.test(key) ? parseInt(key, 10) : Infinity };
		}).sort(function (a, b) {
			return a.n === b.n ? a.i - b.i : (a.n < b.n ? -1 : 1);
		}).map(function (x) { return x.i; });
	}

	/**
	 * The check-in question's sentence about the lines left on "auto"
	 * (pure, 0.46.38.1): "Lines 4, 9: no tank chosen — the site picks
	 * one." '' when every line with live fish has a tank (or a split).
	 *
	 * @param {number[]} numbers The line numbers (#) as shown.
	 * @param {Object}   words   autoTankOne, autoTankMany.
	 * @return {string}
	 */
	function autoTankText(numbers, words) {
		var w = words || {};
		var list = (numbers || []).filter(function (n) { return parseInt(n, 10) > 0; });
		if (!list.length) {
			return '';
		}
		return list.length === 1 ? fmt(w.autoTankOne || 'Line %s: no tank chosen — the site picks one.', String(list[0])) : fmt(w.autoTankMany || 'Lines %s: no tank chosen — the site picks one.', list.join(', '));
	}

	/**
	 * What the Stays tab's "Add fish already here" posts (pure): the same
	 * fields as the phone's sheet. An empty date is Unknown; in a clean
	 * tank an empty "Cleared on" is Unknown too (a fish there counts as
	 * cleared), in a quarantine tank it is "not cleared yet".
	 *
	 * @param {Object} v tank, area (clean|spa), text, picked ({name, product_id}), unknown, qty, size,
	 *                   arrived, cleared, supplier, origin.
	 * @return {Object}
	 */
	function existingPost(v) {
		v = v || {};
		var trim = function (value) { return String(value === null || typeof value === 'undefined' ? '' : value).replace(/^\s+|\s+$/g, ''); };
		var date = function (value) { return /^\d{4}-\d{2}-\d{2}$/.test(trim(value)) ? trim(value) : ''; };
		var text = trim(v.text);
		var unknown = !!v.unknown;
		var qty = parseInt(v.qty, 10);
		return {
			action: 'fishotel_cleanroom_existing',
			tank: parseInt(v.tank, 10) || 0,
			species: unknown ? unknownName(text) : text,
			product_id: !unknown && v.picked && v.picked.name === text ? (parseInt(v.picked.product_id, 10) || 0) : 0,
			unknown: unknown ? 1 : 0,
			qty: qty > 0 ? qty : 1,
			size: trim(v.size),
			arrived: date(v.arrived) || 'unknown',
			cleared: date(v.cleared) || (v.area === 'clean' ? 'unknown' : 'no'),
			supplier: trim(v.supplier) || 'unknown',
			origin: trim(v.origin) || 'unknown'
		};
	}

	/**
	 * What "Fish with no product yet" posts for one fish (pure): 'link'
	 * with the product picked — under the page's own nonce —, or 'draft'
	 * under the draft's own. Null when something is missing (no fish, no
	 * product for a link, no draft nonce: this user may not make products).
	 *
	 * @param {string} op      'link' or 'draft'.
	 * @param {Object} fish    {key, name} — the row's data-key / data-name.
	 * @param {*}      product The product id (link).
	 * @param {Object} nonces  {page, draft, action}.
	 * @return {Object|null}
	 */
	function noProductPost(op, fish, product, nonces) {
		fish = fish || {};
		nonces = nonces || {};
		var key = String(fish.key === null || typeof fish.key === 'undefined' ? '' : fish.key);
		var id = parseInt(product, 10) || 0;
		if (!key || (op !== 'link' && op !== 'draft')) {
			return null;
		}
		if (op === 'link' ? (id < 1 || !nonces.page) : !nonces.draft) {
			return null;
		}
		var fields = {
			action: nonces.action || 'fishotel_cleanroom_no_product',
			op: op,
			nonce: op === 'link' ? nonces.page : nonces.draft,
			key: key,
			name: String(fish.name === null || typeof fish.name === 'undefined' ? '' : fish.name)
		};
		if (op === 'link') {
			fields.product_id = id;
		}
		return fields;
	}

	/**
	 * What picking a suggestion writes on an order line (pure): the fish's
	 * name as it is spelled, its Species row ('' = none — a fish of a fish
	 * order line is an unlisted fish, as a typed name is) and the
	 * scientific name, which only fills an empty field.
	 *
	 * @param {Object} item A suggestion.
	 * @param {string} sci  The line's scientific name as it stands.
	 * @return {{species: string, species_id: (number|string), sci_name: string}}
	 */
	function linePick(item, sci) {
		item = item || {};
		var typed = String(sci === null || typeof sci === 'undefined' ? '' : sci);
		return {
			species: String(item.name || ''),
			species_id: item.species_id || '',
			sci_name: !typed.replace(/^\s+|\s+$/g, '') && item.sci ? String(item.sci) : typed
		};
	}

	/**
	 * The "Correct the fish…" panel's Sci name box after the fish changed
	 * (pure, 0.46.38.1): a box the owner typed in (or filled with "Use
	 * it") is never touched; a fish picked from the list puts in the
	 * scientific name the list shows; the line's own fish typed again keeps
	 * its Sci name; any other fish typed empties the box. The note under
	 * the box shows what the line was sent as while the box is empty.
	 *
	 * @param {Object}  state {orig: the line's Sci name, sent: its "sent as", was: its fish, typed, off, box}.
	 * @param {string}  text  The fish as typed now.
	 * @param {?Object} item  The suggestion picked (null when typed).
	 * @return {{box: string, note: string, pick: boolean, typed: boolean}}
	 */
	function sciAfterFish(state, text, item) {
		var st = state || {};
		var trim = function (value) { return String(value === null || typeof value === 'undefined' ? '' : value).replace(/^\s+|\s+$/g, ''); };
		var out = { box: trim(st.box), pick: false, typed: !!st.typed };
		if (!st.typed) {
			if (item) {
				out.box = trim(item.sci);
				// A fish of the shop or the species list: the server works its name out again. A fish only a
				// fish order or a tank knows is the owner's own: its name goes as typed.
				out.pick = !!(item.product_id || item.species_id);
				out.typed = !out.pick && out.box !== '';
			} else if (nameKeyOf(text) !== '' && nameKeyOf(text) === nameKeyOf(st.was)) {
				out.box = trim(st.orig);
			} else {
				out.box = '';
			}
		}
		out.note = sentNote(st, out.box);
		return out;
	}

	/**
	 * Is the "Correct fish…" panel's Sci name box hidden (pure, 0.46.38.1)?
	 * A group of a split line (others: the fish of the line's other groups,
	 * data-sci-others) corrected to a fish that is not the line's changes
	 * alone unless every other group is already that fish — then it keeps
	 * no Sci name of its own, and a name in the box would be stored
	 * nowhere: the box hides. The line's fish again, or nothing typed yet,
	 * shows it again (Identify::stay()'s rule, the server's twin).
	 *
	 * @param {Object}  state {others: string[], was: the line's fish}.
	 * @param {string}  text  The fish as typed now.
	 * @param {?Object} item  The suggestion picked (null when typed).
	 * @return {boolean}
	 */
	function sciBoxHidden(state, text, item) {
		var st = state || {};
		var others = Array.isArray(st.others) ? st.others : [];
		var fish = nameKeyOf(item && item.name ? item.name : text);
		if (!others.length || fish === '' || fish === nameKeyOf(st.was)) {
			return false;
		}
		return others.some(function (other) { return nameKeyOf(other) !== fish; });
	}

	/**
	 * The "sent as" note under an empty Sci name box (pure): the name kept
	 * as "sent as" (the first one a correction left empty — the server
	 * never overwrites it), else the line's Sci name before this
	 * correction, while the box is empty and "none" was not pressed.
	 *
	 * @param {Object} state orig, sent, off.
	 * @param {string} box   The box now.
	 * @return {string} '' = no note.
	 */
	function sentNote(state, box) {
		var st = state || {};
		var trim = function (value) { return String(value === null || typeof value === 'undefined' ? '' : value).replace(/^\s+|\s+$/g, ''); };
		if (trim(box) !== '' || st.off) {
			return '';
		}
		return trim(st.sent) || trim(st.orig); // The first name kept as "sent as" is what the server keeps (sent_fields()).
	}

	/**
	 * A short note (Admin::short_html(): a Board card's red line, the
	 * Fish groups row's red line and grey note) after a click, a tap,
	 * Enter or Space on its head (pure): open when it was closed, closed
	 * when it was open. Takes and gives what aria-expanded says.
	 *
	 * @param {string|null} expanded The head's aria-expanded now.
	 * @return {boolean} Whether it is open now.
	 */
	function shortOpen(expanded) {
		return String(expanded) !== 'true';
	}

	/**
	 * The day "Check in received fish" really uses (pure; Tie::checkin_day()):
	 * the order's Received date when it is filled and not still to come,
	 * else today.
	 *
	 * @param {string} received The order's Received date (YYYY-MM-DD or '').
	 * @param {string} today    Site date.
	 * @return {{ymd: string, why: string}} why: order | today | future.
	 */
	function checkinDay(received, today) {
		var r = String(received || '');
		var t = String(today || '');
		if (!/^\d{4}-\d{2}-\d{2}$/.test(r)) {
			return { ymd: t, why: 'today' };
		}
		if (r > t) {
			return { ymd: t, why: 'future' };
		}
		return { ymd: r, why: 'order' };
	}

	/**
	 * The confirm sentence of "Check in received fish", with the day it
	 * really uses (pure).
	 *
	 * @param {string}   received The order's Received date.
	 * @param {string}   today    Site date.
	 * @param {Object}   words    confirmCheckinOn / confirmCheckinToday / confirmCheckinFuture.
	 * @param {Function} us       A date for a person (MM-DD-YY).
	 * @param {Object}   qt       Start QT late: {day, dosing, runs (0.46.42: it started already)}, or null.
	 * @param {string}   auto     autoTankText() (0.46.38.1), or ''.
	 * @return {string}
	 */
	function checkinConfirm(received, today, words, us, qt, auto) {
		var w = words || {};
		var show = typeof us === 'function' ? us : function (ymd) { return String(ymd || ''); };
		var day = checkinDay(received, today);
		var text;
		if (day.why === 'order') {
			text = fmt(w.confirmCheckinOn, show(day.ymd));
		} else if (day.why === 'future') {
			text = fmt(w.confirmCheckinFuture, show(day.ymd), show(received));
		} else {
			text = fmt(w.confirmCheckinToday, show(day.ymd));
		}
		if (qt && qt.day) {
			// Start QT late (0.46.36): one more sentence — and, when the building is already being dosed, one more.
			// Its QT runs already (0.46.42): never "until then nothing is dosed for them".
			text += ' ' + (qt.runs
				? fmt(w.earlyConfirm || 'Their QT runs from %1$s. Received stays %2$s.', weekdayOf(qt.day) + ' ' + show(qt.day), show(day.ymd))
				: fmt(w.qtConfirm || '%1$s. Received stays %2$s.', fmt(w.qtStarts || 'QT starts %s', weekdayOf(qt.day) + ' ' + show(qt.day)), show(day.ymd)));
			if (qt.dosing) {
				text += ' ' + String(qt.dosing);
			}
		}
		if (auto) {
			text += '\n\n' + String(auto); // The lines left on "auto" (0.46.38.1): the site picks their tank.
		}
		return text;
	}

	/**
	 * A date plus N days (pure; UTC calendar math, as Replay::add_days()).
	 *
	 * @param {string} ymd  YYYY-MM-DD.
	 * @param {number} days Days.
	 * @return {string} '' when not a date.
	 */
	function addDays(ymd, days) {
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymd || ''));
		if (!m) {
			return '';
		}
		var d = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3] + (parseInt(days, 10) || 0)));
		return d.getUTCFullYear() + '-' + String(d.getUTCMonth() + 1).padStart(2, '0') + '-' + String(d.getUTCDate()).padStart(2, '0');
	}

	/** Mon / Tue / … of a YYYY-MM-DD (pure; '' when not a date). */
	function weekdayOf(ymd) {
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymd || ''));
		if (!m) {
			return '';
		}
		return ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][new Date(Date.UTC(+m[1], +m[2] - 1, +m[3])).getUTCDay()];
	}

	/** Days from a to b (pure; b − a). */
	function daysBetween(a, b) {
		var pa = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(a || ''));
		var pb = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(b || ''));
		if (!pa || !pb) {
			return null;
		}
		return Math.round((Date.UTC(+pb[1], +pb[2] - 1, +pb[3]) - Date.UTC(+pa[1], +pa[2] - 1, +pa[3])) / 86400000);
	}

	/* Decision 2: QT may start at most this many days after Received, and be planned at most this many days
	   ahead (Replay::QT_START_MAX_LATE / QT_START_MAX_AHEAD; qt-start-limits-test.php compares them). */
	var QT_START_MAX_LATE = 14;
	var QT_START_MAX_AHEAD = 14;

	/**
	 * Start QT late (0.46.36): the days the tick's date may take and what it
	 * is filled with (pure; QT_START_MAX_LATE above): from the
	 * Received day the check-in will use to 14 days after it (never more
	 * than 14 days ahead of today); filled with today when that Received day
	 * is past, else the day after it.
	 *
	 * @param {string} received The order's Received date.
	 * @param {string} today    Site date.
	 * @return {{received: string, min: string, max: string, fill: string, ago: number}}
	 */
	function qtWindow(received, today) {
		var day = checkinDay(received, today).ymd;
		var max = addDays(day, QT_START_MAX_LATE);
		var ahead = addDays(today, QT_START_MAX_AHEAD);
		if (ahead && max > ahead) {
			max = ahead;
		}
		return { received: day, min: day, max: max, fill: day < String(today) ? String(today) : addDays(day, 1), ago: Math.max(0, daysBetween(day, today) || 0) };
	}

	/**
	 * Whether a QT start may be written for a check-in (pure;
	 * Replay::qt_start_check()): '' (yes), 'pick' (no date), 'before', 'late'.
	 *
	 * @param {string} day      The day typed.
	 * @param {string} received The Received day the check-in uses.
	 * @param {string} today    Site date.
	 * @return {string}
	 */
	function qtCheck(day, received, today) {
		if (!/^\d{4}-\d{2}-\d{2}$/.test(String(day || ''))) {
			return 'pick';
		}
		var w = qtWindow(received, today);
		if (day < w.min) {
			return 'before';
		}
		if (day > addDays(w.min, QT_START_MAX_LATE) || (addDays(today, QT_START_MAX_AHEAD) && day > addDays(today, QT_START_MAX_AHEAD))) {
			return 'late';
		}
		return '';
	}

	/**
	 * The words beside the tick's date (pure): "Mon — 3 days after Received".
	 *
	 * @param {string} day      The QT start.
	 * @param {string} received The Received day the check-in uses.
	 * @param {Object} words    qtAfter / qtAfter1.
	 * @return {string}
	 */
	function qtWhen(day, received, words) {
		var n = daysBetween(received, day);
		var w = words || {};
		if (n === null || n < 1) {
			return '';
		}
		return n === 1 ? fmt(w.qtAfter1 || '%s — 1 day after Received', weekdayOf(day)) : fmt(w.qtAfter || '%1$s — %2$d days after Received', weekdayOf(day), n);
	}

	/**
	 * How the ticked groups' fish compare with a line (pure; Tie::count_kind()).
	 *
	 * @param {number} received Received.
	 * @param {number} doa      DOA typed.
	 * @param {number} total    Fish in the ticked groups.
	 * @return {string} none | fits | more | fewer.
	 */
	function tieKind(received, doa, total) {
		var r = Math.max(0, parseInt(received, 10) || 0);
		var wentIn = Math.max(0, r - Math.max(0, parseInt(doa, 10) || 0));
		var t = Math.max(0, parseInt(total, 10) || 0);
		if (t === 0) {
			return 'none';
		}
		if (t > r) {
			return 'more';
		}
		return t < wentIn ? 'fewer' : 'fits';
	}

	/**
	 * A line's count in one sentence (pure; Tie::count_text(), the same
	 * templates — fixtures/tie-counts.json).
	 *
	 * @param {number} received Received.
	 * @param {number} doa      DOA typed.
	 * @param {number} total    Fish in the ticked groups.
	 * @param {number} groups   Groups ticked.
	 * @param {Object} w        Tie::count_words().
	 * @param {boolean} other   A ticked group holds another fish or size than
	 *                          the line says: never "That fits." (fitsOther).
	 * @return {string}
	 */
	function tieCount(received, doa, total, groups, w, other) {
		w = w || {};
		var r = Math.max(0, parseInt(received, 10) || 0);
		var d = Math.max(0, parseInt(doa, 10) || 0);
		var t = Math.max(0, parseInt(total, 10) || 0);
		var g = Math.max(0, parseInt(groups, 10) || 0);
		var wentIn = Math.max(0, r - d);
		var one = g <= 1 ? '1' : '';
		var lead = g > 1 ? fmt(w.lead, g) : '';
		switch (tieKind(r, d, t)) {
			case 'none':
				return String(w.none || '');
			case 'more':
				return lead + fmt(w['more' + one], t, r);
			case 'fewer':
				return lead + fmt(w['fewer' + one], t, wentIn, r, d, wentIn - t);
		}
		return lead + fmt(w[(other ? 'fitsOther' : 'fits') + one], t, r, d);
	}

	/**
	 * Whether a line's ticked rows hold a group of another fish or size
	 * (pure): its count then never says "That fits.", and its "No group …
	 * looks like these fish" is hidden.
	 *
	 * @param {Array<{warn: string}>} list The line's ticked rows (tieTicks()).
	 * @return {boolean}
	 */
	function tieWarned(list) {
		return (list || []).some(function (t) { return !!(t && t.warn); });
	}

	/**
	 * Whether a reply's reload should open the page at its top (pure): when
	 * its words are flashed there, they are what the owner must read.
	 *
	 * @param {Object} data The reply's data.
	 * @return {boolean}
	 */
	function reloadAtTop(data) {
		return !!(data && data.flashed);
	}

	/**
	 * Whether a group picked with "Another group…" holds a line's fish (pure;
	 * Tie::mismatch_text()'s test): the same product, or the same name (one
	 * of the line's names); a size differs only when both have one.
	 *
	 * @param {Object} line  fish ('a|b' name keys), product, size.
	 * @param {Object} group fish (name key), product, size.
	 * @return {{fish: boolean, size: boolean}}
	 */
	function tieSameFish(line, group) {
		var l = line || {};
		var g = group || {};
		var keys = String(l.fish || '').split('|').filter(function (k) { return k !== ''; });
		var lp = String(l.product || '');
		var gp = String(g.product || '');
		var fish = (lp !== '' && lp === gp) || (String(g.fish || '') !== '' && keys.indexOf(String(g.fish)) !== -1);
		var ls = String(l.size || '');
		var gs = String(g.size || '');
		return { fish: fish, size: ls === '' || gs === '' || ls === gs };
	}

	/**
	 * The groups ticked on more than one line (pure): the page refuses them
	 * before its question, as the server does.
	 *
	 * @param {Object} ties Line id → [{head}].
	 * @return {Array<{head: number, lines: string[]}>}
	 */
	function tieDoubles(ties) {
		var lines = {};
		var order = [];
		Object.keys(ties || {}).forEach(function (line) {
			(ties[line] || []).forEach(function (t) {
				var head = parseInt(t.head, 10) || 0;
				if (!lines[head]) {
					lines[head] = [];
					order.push(head);
				}
				if (lines[head].indexOf(String(line)) === -1) {
					lines[head].push(String(line));
				}
			});
		});
		var out = [];
		order.forEach(function (head) {
			if (lines[head].length > 1) {
				out.push({ head: head, lines: lines[head] });
			}
		});
		return out;
	}

	/**
	 * The guard's button: how many lines it checks in, and which (up to
	 * three), pure.
	 *
	 * @param {string[]} names The lines it would check in ("line 6 Test Mandarin").
	 * @param {Object}   w     guardNone, guardGo, guardGo1, guardNamed.
	 * @return {string}
	 */
	function guardGoText(names, w) {
		var list = names || [];
		var words = w || {};
		if (!list.length) {
			return String(words.guardNone || 'Nothing else to check in');
		}
		var count = list.length === 1 ? String(words.guardGo1 || 'Check in 1 line') : fmt(words.guardGo || 'Check in %d lines', list.length);
		return list.length <= 3 ? fmt(words.guardNamed || '%1$s (%2$s)', count, list.join('; ')) : count;
	}

	/**
	 * What to alert after a reply before the page reloads (pure): nothing
	 * when the server keeps the words for the reloaded page (flashed).
	 *
	 * @param {Object} data     The reply's data.
	 * @param {string} fallback Words when the reply has none.
	 * @return {string}
	 */
	function replyAlert(data, fallback) {
		var d = data || {};
		if (d.flashed) {
			return '';
		}
		return String(d.message || fallback || '');
	}

	/**
	 * A supplier's price as money (pure; Costing::dollars()): "$12.34",
	 * "$1,234.50" — a dollar sign and two decimals, to the nearest cent.
	 * '' for no number.
	 *
	 * @param {*} value A price (number or text).
	 * @return {string}
	 */
	function dollars(value) {
		if (value === null || typeof value === 'undefined' || value === '' || typeof value === 'boolean') {
			return '';
		}
		var n = Number(value);
		if (!isFinite(n)) {
			return '';
		}
		var cents = Math.round(Math.abs(n) * 100 + 1e-7);
		var whole = String(Math.floor(cents / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
		var frac = String(cents % 100);
		return (n < 0 && cents > 0 ? '-' : '') + '$' + whole + '.' + (frac.length < 2 ? '0' + frac : frac);
	}

	/**
	 * A price typed in the Cost box (pure; Costing::cost_in()): a dollar
	 * sign, spaces and thousands commas are fine; a decimal comma, a
	 * minus or letters are no amount.
	 *
	 * @param {*} text What the box holds.
	 * @return {{state: string, value: (number|null)}} state: blank | ok | bad.
	 */
	function costIn(text) {
		var plain = String(text === null || typeof text === 'undefined' ? '' : text).replace(/\s+/g, '');
		if (plain === '') {
			return { state: 'blank', value: null };
		}
		if (plain.charAt(0) === '$') {
			plain = plain.substring(1);
		}
		if (/^\d{1,3}(,\d{3})+(\.\d*)?$/.test(plain)) {
			plain = plain.replace(/,/g, '');
		}
		if (!/^(\d+(\.\d*)?|\.\d+)$/.test(plain) || Number(plain) > 999999.99) {
			return { state: 'bad', value: null };
		}
		return { state: 'ok', value: Number(plain) };
	}

	/**
	 * A forum thread link as typed (pure; Orders::forum_url_in()): '' for
	 * an empty box, the one whole web address (http:// or https://, a host
	 * with a dot, or localhost; no space; at most 255 characters), else
	 * false.
	 *
	 * @param {*} text What the box holds.
	 * @return {string|boolean}
	 */
	function forumUrlIn(text) {
		var url = String(text === null || typeof text === 'undefined' ? '' : text).replace(/^\s+|\s+$/g, '');
		if (url === '') {
			return '';
		}
		if (url.length > 255 || !/^https?:\/\/([a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+|localhost)(?::\d{1,5})?(?:[\/?#][^\s<>"]*)?$/i.test(url)) {
			return false;
		}
		return url;
	}

	/**
	 * The ONE web address in an order's notes and the notes without it
	 * (pure; Orders::notes_address(), fixtures/forum-addresses.json).
	 *
	 * @param {string} notes The notes.
	 * @return {{address: string, rest: string}}
	 */
	function notesAddress(notes) {
		var text = String(notes === null || typeof notes === 'undefined' ? '' : notes);
		var none = { address: '', rest: text };
		var found = [];
		var re = /https?:\/\/[^\s<>"]+/gi;
		var m;
		while ((m = re.exec(text)) !== null) {
			found.push({ text: m[0], at: m.index });
		}
		if (found.length !== 1) {
			return none;
		}
		var address = found[0].text.replace(/[.,;:!?)\]}']+$/, '');
		if (address === '' || forumUrlIn(address) === false) {
			return none;
		}
		var before = text.substring(0, found[0].at);
		var after = text.substring(found[0].at + address.length);
		var start = before.lastIndexOf('\n') + 1;
		var end = after.indexOf('\n');
		var line = before.substring(start) + (end === -1 ? after : after.substring(0, end));
		var rest;
		if (line.replace(/\s+/g, '') === '') {
			rest = end === -1 ? before.substring(0, Math.max(0, start - 1)) : before.substring(0, start) + after.substring(end + 1);
		} else {
			rest = before + after;
		}
		rest = rest.replace(/\(\s*\)|\[\s*\]/g, '')
			.replace(/[ \t]+([.,;:!?])/g, '$1')
			.replace(/[ \t]{2,}/g, ' ')
			.replace(/[ \t]+$/gm, '')
			.replace(/^[ \t]+/gm, '')
			.replace(/^\s+|\s+$/g, '');
		return { address: address, rest: rest };
	}

	/**
	 * Take the nonces the heartbeat brought (pure; Admin::refresh_nonces()):
	 * only non-empty strings replace the page's own; says whether any did.
	 * saleNonce is the order page's Ready to ship card's.
	 *
	 * @param {Object} conf  The page's settings (fhCleanRoomAdmin).
	 * @param {Object} fresh {nonce, settingsNonce, saleNonce} or nothing.
	 * @return {boolean}
	 */
	function takeNonces(conf, fresh) {
		var took = false;
		if (!conf || !fresh || typeof fresh !== 'object') {
			return false;
		}
		['nonce', 'settingsNonce', 'saleNonce'].forEach(function (k) {
			if (typeof fresh[k] === 'string' && fresh[k] !== '') {
				conf[k] = fresh[k];
				took = true;
			}
		});
		return took;
	}

	/**
	 * Whether a reply is WordPress refusing the request itself (pure):
	 * admin-ajax answers "-1" when the page's security key (nonce) is too
	 * old, and "0" when nobody is logged in any more. The page then says
	 * so in plain words and keeps what was typed.
	 *
	 * @param {*} reply A reply body, a jqXHR, or {responseJSON}.
	 * @return {string} 'nonce' | 'login' | ''.
	 */
	function staleReply(reply) {
		var text = null;
		if (reply === 0 || reply === -1 || reply === '0' || reply === '-1') {
			text = String(reply);
		} else if (reply && typeof reply === 'object') {
			if (Object.prototype.hasOwnProperty.call(reply, 'responseJSON') && (reply.responseJSON === 0 || reply.responseJSON === -1)) {
				text = String(reply.responseJSON);
			} else if (typeof reply.responseText === 'string') {
				text = reply.responseText.replace(/^\s+|\s+$/g, '');
			}
		}
		if (text === '-1') {
			return 'nonce';
		}
		if (text === '0') {
			return 'login';
		}
		return '';
	}

	/**
	 * What a form holds, as one text (pure): every named field and its
	 * value, by name (fields of one name in the order given). Two snapshots
	 * that differ mean something was typed — where a row stands on the page
	 * is no typing (0.46.38.1: the lines that did not come are SHOWN at the
	 * bottom after a Save; the order a Save posts is the line order).
	 *
	 * @param {Object[]} fields serializeArray(): {name, value}.
	 * @return {string}
	 */
	function formSnapshot(fields) {
		return JSON.stringify((fields || []).map(function (f, i) {
			var value = f ? f.value : '';
			return [String(f ? f.name : ''), value === null || typeof value === 'undefined' ? '' : String(value), i];
		}).sort(function (a, b) {
			return a[0] === b[0] ? a[2] - b[2] : (a[0] < b[0] ? -1 : 1);
		}).map(function (pair) {
			return [pair[0], pair[1]];
		}));
	}

	/**
	 * Whether leaving the order page would lose typing (pure): the top
	 * card and the lines differ from what was loaded or last saved, or the
	 * Ready to ship day does — unless the page is going away because a
	 * Save, Add lines or Check in succeeded (leaving), and the Ready to
	 * ship day not while its own Save is posting it.
	 *
	 * @param {Object} s {saved, now, saleSaved, saleNow, leaving, saleSubmitting}.
	 * @return {boolean}
	 */
	function unsaved(s) {
		s = s || {};
		if (s.leaving) {
			return false;
		}
		if (s.saved !== s.now) {
			return true;
		}
		if (s.qtTyped) {
			return true; // Start QT late ticked, or a QT start card day typed, and not used yet (0.46.36).
		}
		return !s.saleSubmitting && String(s.saleSaved || '') !== String(s.saleNow || '');
	}

	/**
	 * The browser's own "Leave this page?" (pure but for the event): asks
	 * — preventDefault() and an empty returnValue — only when unsaved()
	 * says something typed would be lost; else lets the page go.
	 *
	 * @param {Object} e The beforeunload event (jQuery's or the browser's).
	 * @param {Object} s unsaved()'s state.
	 * @return {string|undefined} '' when it asks.
	 */
	function beforeLeave(e, s) {
		if (!unsaved(s)) {
			return undefined;
		}
		if (e && typeof e.preventDefault === 'function') {
			e.preventDefault();
		}
		if (e && e.originalEvent) {
			e.originalEvent.returnValue = '';
		}
		return '';
	}

	/**
	 * What counts as saved once a Save's answer has come (pure): the page
	 * as the answer left it — unless something was typed while the Save
	 * was waiting (the page then differs from what was posted). That
	 * typing was not saved, so nothing counts as saved ('' is no
	 * snapshot) and leaving asks.
	 *
	 * @param {string} posted    formSnapshot() of what the Save posted.
	 * @param {string} atReply   formSnapshot() when the answer came.
	 * @param {string} afterFill formSnapshot() once the answer was filled in.
	 * @return {string}
	 */
	function savedAfterReply(posted, atReply, afterFill) {
		return posted === atReply ? afterFill : '';
	}

	/**
	 * A Cost box once a Save's answer has come (pure): the price as saved
	 * ("$12.30" for a typed 12.3) — unless the box was typed over while
	 * the Save was waiting: then what is in it now stays.
	 *
	 * @param {string} now    What the box holds now.
	 * @param {string} posted What the box held when the Save posted.
	 * @param {*}      saved  The answer's text for it ('$12.30'), or nothing.
	 * @return {string}
	 */
	function costAfterReply(now, posted, saved) {
		return typeof saved === 'string' && String(now) === String(posted) ? saved : String(now);
	}

	/**
	 * Whether "Start QT late" holds something not kept (pure): the tick
	 * changed from how it was drawn (or last kept), or, drawn ticked, its
	 * day changed. A day the tick fills in by itself counts through the
	 * tick. No control: nothing.
	 *
	 * @param {Object} tick The checkbox (checked, defaultChecked).
	 * @param {Object} date The date input (value, defaultValue).
	 * @return {boolean}
	 */
	function qtLateTyped(tick, date) {
		return !!tick && (tick.checked !== tick.defaultChecked || (tick.checked && !!date && String(date.value || '') !== String(date.defaultValue || '') && !!tick.defaultChecked));
	}

	/**
	 * What the order's Save posts for "Start QT late" (pure; 0.46.38):
	 * nothing when the control is not on the page; else that it is there,
	 * whether it is ticked and its day — and what was posted, for the
	 * answer.
	 *
	 * @param {Object} tick  The checkbox, or nothing.
	 * @param {Object} date  The date input, or nothing.
	 * @param {string} drawn The day kept for the order when the page was drawn (or last saved), '' for
	 *                       none — posted as qt_late_drawn so an unticked Save forgets only that (round 2).
	 *                       Not given: the tick's own data-pending (dataset.pending), when it has one.
	 * @return {{fields: Object[], ticked: boolean, day: string, drawn: string}}
	 */
	function qtLatePost(tick, date, drawn) {
		if (!tick) {
			return { fields: [], ticked: false, day: '', drawn: '' };
		}
		if (typeof drawn !== 'string' && tick.dataset && typeof tick.dataset.pending === 'string') {
			drawn = tick.dataset.pending;
		}
		var ticked = !!tick.checked;
		var day = ticked && date ? String(date.value || '') : '';
		var fields = [
			{ name: 'qt_late_save', value: '1' },
			{ name: 'qt_late_tick', value: ticked ? '1' : '0' },
			{ name: 'qt_late_day', value: day }
		];
		if (typeof drawn === 'string') {
			fields.push({ name: 'qt_late_drawn', value: drawn });
		}
		return {
			fields: fields,
			ticked: ticked,
			day: day,
			drawn: typeof drawn === 'string' ? drawn : ''
		};
	}

	/**
	 * What the order's Save posts of "Where these fish are now" (pure;
	 * 0.46.42): the ticked buildings, the ones the page was drawn with, and
	 * the press of the QT record the page knows of. No boxes: nothing.
	 *
	 * @param {HTMLElement[]} boxes The tick boxes.
	 * @param {string}        gen   The record's press as drawn.
	 * @return {Object[]}
	 */
	function earlyWherePost(boxes, gen) {
		var list = Array.prototype.slice.call(boxes || []);
		if (!list.length) {
			return [];
		}
		var of = function (key) {
			return list.filter(function (box) { return box[key]; }).map(function (box) { return String(box.value); });
		};
		return [
			{ name: 'early_where_save', value: '1' },
			{ name: 'early_where_drawn', value: of('defaultChecked').join(',') },
			{ name: 'early_gen', value: String(gen || '0') }
		].concat(of('checked').map(function (id) {
			return { name: 'early_where[]', value: id };
		}));
	}

	/**
	 * What Check in received fish posts of the QT record its page knows
	 * (pure; 0.46.42): the press it was drawn with, or the one its own Save
	 * brought back. The server refuses a page that is behind
	 * (Early_Qt_Order::behind()).
	 *
	 * @param {Object} reply The answer of the Save that went first.
	 * @param {string} gen   The record's press as drawn (undefined: the page has none).
	 * @return {Object}
	 */
	function checkinGen(reply, gen) {
		var press = reply && typeof reply.early_gen !== 'undefined' ? reply.early_gen : gen;
		return typeof press === 'undefined' ? {} : { early_gen: String(press) };
	}

	/**
	 * The Received day the words beside the tick's date count from (pure;
	 * 0.46.42): none while fish wait to be counted and no date is typed —
	 * nobody said when they came.
	 *
	 * @param {string}  typed   The Received box.
	 * @param {string}  used    The day a check-in would use (qtWindow().received).
	 * @param {boolean} waiting The page has "Where these fish are now".
	 * @return {string}
	 */
	function qtWhenReceived(typed, used, waiting) {
		return waiting && !typed ? '' : used;
	}

	/**
	 * After the Save's answer (0.46.38): when it kept what was posted, or
	 * forgot it because it was posted unticked, that is the control's
	 * saved state now — so leaving does not ask about it; what was typed
	 * while the Save was on its way still counts. Not kept, or an answer
	 * that says nothing about it: nothing changes, and leaving still asks.
	 *
	 * @param {string} state  The answer's qt_late: kept | forgotten | not_kept | ''.
	 * @param {Object} posted qtLatePost() of that Save.
	 * @param {Object} tick   The checkbox.
	 * @param {Object} date   The date input.
	 * @return {string} The day kept for the order now, as far as this page knows: what the next Save posts as
	 *                  the day it was drawn with ('' for none). Changed in another window: the page reloads
	 *                  on it, and leaving does not ask (round 2).
	 */
	function qtLateAfterSave(state, posted, tick, date) {
		var drawn = qtLateFollow(state, posted, tick, date);
		if (tick && tick.dataset && typeof tick.dataset.pending === 'string') {
			tick.dataset.pending = drawn; // What the next Save posts as the day the page knows of.
		}
		return drawn;
	}

	/** The body of qtLateAfterSave(): the defaults follow the answer; the day kept now is returned. */
	function qtLateFollow(state, posted, tick, date) {
		var drawn = posted && typeof posted.drawn === 'string' ? posted.drawn : '';
		if (!tick || !posted || !posted.fields.length) {
			return drawn;
		}
		if (state === 'kept' && posted.ticked) {
			tick.defaultChecked = true;
			if (date) {
				date.defaultValue = posted.day;
			}
			return posted.day;
		}
		if (state === 'forgotten' && !posted.ticked) {
			tick.defaultChecked = false;
			return '';
		}
		if (state === 'not_kept') {
			return ''; // An older day is forgotten with it.
		}
		if (state === 'changed') {
			tick.defaultChecked = tick.checked; // The page reloads on what the other window kept.
			if (date) {
				date.defaultValue = date.value;
			}
		}
		return drawn;
	}

	/**
	 * The Save's words with the Start QT late warning taken apart (pure;
	 * round 2 of 0.46.38): "Fish order saved." stays as it is (green); the
	 * not-kept or changed-in-another-window sentence is shown on its own, in
	 * the page's warning / error style.
	 *
	 * @param {{status: string, lasting: string}} said saveReply().
	 * @param {string}                           note The answer's qt_late_note ('' = none).
	 * @return {{status: string, lasting: string, warning: string}}
	 */
	function qtLateSaid(said, note) {
		var out = { status: String((said && said.status) || ''), lasting: String((said && said.lasting) || ''), warning: '' };
		note = String(note || '');
		if (!note) {
			return out;
		}
		['status', 'lasting'].forEach(function (key) {
			var at = out[key].indexOf(note);
			if (at !== -1) {
				out[key] = (out[key].slice(0, at) + out[key].slice(at + note.length)).replace(/\s+$/, '').replace(/^\s+/, '');
			}
		});
		out.warning = note;
		return out;
	}

	/**
	 * The words a Save that did not go through leaves beside the Save
	 * button (0.46.38.1): they stay there — no fading — until the next Save
	 * or the next thing typed, because a Save no longer moves the page and
	 * the notice at the top may be out of sight. A message that already
	 * says nothing was saved is kept as it is.
	 *
	 * @param {string} message What the server or the browser said.
	 * @param {Object} [words] The page's i18n (notSaved).
	 * @return {string}
	 */
	function saveFailedText(message, words) {
		var lead = (words && words.notSaved) || 'Not saved.';
		var msg = String(message || '').replace(/^\s+|\s+$/g, '');
		if (msg === '') {
			return lead;
		}
		if (/^(nothing was saved|not saved)\b/i.test(msg)) {
			return msg;
		}
		return lead + ' ' + msg;
	}

	var api = {
		saveFailedText: saveFailedText,
		qtLateTyped: qtLateTyped,
		qtLatePost: qtLatePost,
		qtLateAfterSave: qtLateAfterSave,
		qtLateSaid: qtLateSaid,
		takeNonces: takeNonces,
		beforeLeave: beforeLeave,
		savedAfterReply: savedAfterReply,
		costAfterReply: costAfterReply,
		staleReply: staleReply,
		formSnapshot: formSnapshot,
		unsaved: unsaved,
		forumUrlIn: forumUrlIn,
		notesAddress: notesAddress,
		dollars: dollars,
		costIn: costIn,
		tieSameFish: tieSameFish,
		tieDoubles: tieDoubles,
		guardGoText: guardGoText,
		replyAlert: replyAlert,
		tieWarned: tieWarned,
		reloadAtTop: reloadAtTop,
		checkinDay: checkinDay,
		checkinConfirm: checkinConfirm,
		addDays: addDays,
		weekdayOf: weekdayOf,
		qtWindow: qtWindow,
		earlyWherePost: earlyWherePost,
		checkinGen: checkinGen,
		qtWhenReceived: qtWhenReceived,
		qtCheck: qtCheck,
		QT_START_MAX_LATE: QT_START_MAX_LATE,
		QT_START_MAX_AHEAD: QT_START_MAX_AHEAD,
		qtWhen: qtWhen,
		tieKind: tieKind,
		tieCount: tieCount,
		shortOpen: shortOpen,
		stayDateAsk: stayDateAsk,
		moveFields: moveFields,
		suggestTag: suggestTag,
		suggestPlace: suggestPlace,
		linePick: linePick,
		sciAfterFish: sciAfterFish,
		sciBoxHidden: sciBoxHidden,
		sentNote: sentNote,
		existingPost: existingPost,
		noProductPost: noProductPost,
		emptyText: emptyText,
		packLines: packLines,
		postOrder: postOrder,
		autoTankText: autoTankText,
		saveReply: saveReply,
		wellFormed: wellFormed,
		renumber: renumber,
		followOptions: followOptions,
		untilFor: untilFor,
		bulkReadyFields: bulkReadyFields,
		bulkCountText: bulkCountText,
		suggestImportFees: suggestImportFees,
		unknownName: unknownName,
		knownName: knownName,
		fmt: fmt,
		num: num,
		boxPct: boxPct,
		boxNo: boxNo,
		boxState: boxState,
		boxSummary: boxSummary,
		boxSummaryRows: boxSummaryRows,
		boxTotalText: boxTotalText,
		findShare: findShare,
		suggestPct: suggestPct,
		suggestFor: suggestFor,
		suggestText: suggestText,
		howFull: howFull,
		howFullText: howFullText
	};

	root.fhCleanRoomAdmin = root.fhCleanRoomAdmin || {};
	root.fhCleanRoomAdmin.helpers = api;

	if (typeof module !== 'undefined' && module.exports) {
		module.exports = api;
	}

	if (!$) {
		return;
	}

	var cfg = root.fhCleanRoomAdmin || {};
	var i18n = cfg.i18n || {};

	// A page left open a long time keeps working (0.46.35): every heartbeat asks for this page's
	// nonces (Admin::refresh_nonces()), and WordPress hands them over once the page's own are old —
	// the way wp-admin refreshes the post screen's —, so Save, Read it and Add lines go on without a
	// reload (a reload would empty what is typed). While logged out the heartbeat runs fast, so the
	// new ones come seconds after logging in again in WordPress's own box.
	$(document).on('heartbeat-send.fhCleanRoom', function (e, data) {
		if (data && typeof data === 'object') {
			data.fishotel_cleanroom_nonces = 1;
			// An order page with a Ready to ship card: its own nonce (per order) comes too.
			var saleOrder = parseInt($('#fh-cr-sale-form').find('[name="order_id"]').val(), 10);
			if (saleOrder > 0) {
				data.fishotel_cleanroom_nonces_order = saleOrder;
			}
		}
	}).on('heartbeat-tick.fhCleanRoom', function (e, data) {
		data = data || {};
		if (takeNonces(cfg, data.fishotel_cleanroom_nonces) && cfg.saleNonce) {
			// The card's Save, and the day Add lines and Check in send, read the nonce from its form.
			$('#fh-cr-sale-form').find('[name="_wpnonce"]').val(cfg.saleNonce);
		}
		if (data['wp-auth-check'] === false && root.wp && root.wp.heartbeat) {
			root.wp.heartbeat.interval('fast', 30);
		}
	});

	/** Ask the heartbeat at once (new nonces; WordPress's log-in box when logged out). */
	function askNonces() {
		if (root.wp && root.wp.heartbeat && typeof root.wp.heartbeat.connectNow === 'function') {
			root.wp.heartbeat.interval('fast', 30);
			root.wp.heartbeat.connectNow();
		}
	}
	cfg.askNonces = askNonces;

	// "suggested <date>" beside a sale-date picker (the order page, the
	// product page): fills that picker — nothing is saved until Save /
	// Update, and the suggestion is never stored by itself.
	$(document).on('click', '.fh-cr-suggest-date', function (e) {
		e.preventDefault();
		var target = root.document.getElementById(String($(this).data('target') || ''));
		if (target) {
			target.value = String($(this).data('date') || '');
			$(target).trigger('change');
		}
	});

	// A short note (the Board's cards, the Fish groups rows): the head is a
	// button — a click, a tap, Enter or Space shows the rest under it, and
	// hides it again. The whole sentence is also the head's title (hover).
	$(document).on('click', '.fh-cr-short__head', function (e) {
		e.preventDefault();
		var $head = $(this);
		var open = shortOpen($head.attr('aria-expanded'));
		$head.attr('aria-expanded', open ? 'true' : 'false');
		$head.siblings('.fh-cr-short__more').prop('hidden', !open);
	});

	// The Board: a click or a tap anywhere on a tank card's line opens it
	// — the name in full and its groups one by one — and closes it again.
	// The name is the button, so the keyboard opens it too; a link inside
	// the opened part is followed, not swallowed.
	$(document).on('click', '.fh-cr-cardline', function (e) {
		if ($(e.target).closest('a, .fh-cr-cardline__more, .fh-cr-short').length) {
			return;
		}
		var $line = $(this);
		var $more = $line.children('.fh-cr-cardline__more');
		var open = !!$more.prop('hidden');
		$more.prop('hidden', !open);
		$line.toggleClass('is-open', open).children('.fh-cr-cardline__name').attr('aria-expanded', open ? 'true' : 'false');
	});

	/* stay (0.46.42): it says what to do next, so it does not fade — it goes with the next press (clearNotice()). */
	function notice(cls, msg, stay) {
		var $wrap = $('.fh-cr-wrap');
		if (!$wrap.length) {
			root.alert(msg);
			return;
		}
		$wrap.find('.fishotel-misc-notice--ajax').remove();
		var $box = $('<div class="fishotel-misc-notice fishotel-misc-notice--ajax ' + cls + '"></div>')
			.text(msg)
			.insertAfter($wrap.find('.fh-cr-tabs'));
		if (stay) {
			$box.addClass('fishotel-misc-notice--stay').attr('role', 'alert');
			if ($box[0].scrollIntoView) {
				$box[0].scrollIntoView({ block: 'nearest' });
			}
			return;
		}
		$box.delay(4000).fadeOut(300, function () { $(this).remove(); });
	}
	function clearNotice() {
		$('.fishotel-misc-notice--stay').remove();
	}
	function staysOnPage(res) {
		var data = (res && res.data) || (res && res.responseJSON && res.responseJSON.data) || {};
		return data.stay === true;
	}

	/* What fail() says, in words (0.46.38.1: the failed Save's status line says it too). */
	function failMessage(res) {
		var stale = staleReply(res);
		if (stale) {
			return stale === 'login' ? (i18n.staleLogin || 'You are logged out.') : (i18n.staleNonce || 'This page is too old to save.');
		}
		return (res && res.data && res.data.message) || (res && res.responseJSON && res.responseJSON.data && res.responseJSON.data.message) || (i18n.error || 'Something went wrong.');
	}

	function fail(res) {
		var stale = staleReply(res);
		if (stale) {
			// WordPress refused the request itself: nothing was saved, and nothing typed is lost.
			notice('fishotel-misc-notice--error', stale === 'login' ? (i18n.staleLogin || 'You are logged out.') : (i18n.staleNonce || 'This page is too old to save.'));
			askNonces();
			return;
		}
		var msg = (res && res.data && res.data.message) || (res && res.responseJSON && res.responseJSON.data && res.responseJSON.data.message) || (i18n.error || 'Something went wrong.');
		notice('fishotel-misc-notice--error', msg, staysOnPage(res));
	}

	function ajaxUrl() {
		return cfg.ajaxUrl || root.ajaxurl;
	}

	/**
	 * A suggestion dropdown under an input: posts the species action
	 * (op 'suggest' or 'products') after a pause and lists the items;
	 * mousedown on an item hands it to onPick (so the input's blur does
	 * not close the list first).
	 */
	function closeSuggest() {
		$('.fh-cr-suggest').remove();
	}

	/**
	 * What a suggestion list says when the search found nothing: the box
	 * that links a PRODUCT has its own words (there is no "unlisted
	 * species" to type there) — where it looked and how it reads.
	 *
	 * @param {string} op      'suggest' or 'products'.
	 * @param {Object} strings noMatch, noProduct (English fallbacks).
	 * @return {string}
	 */
	function emptyText(op, strings) {
		var s = strings || {};
		return op === 'products' ? (s.noProduct || 'No fish product matches.') : (s.noMatch || 'No match.');
	}

	/**
	 * The small tag beside a fish the search suggests (pure): where a fish
	 * that only a fish order line or a group in a tank names comes from
	 * ("on fish order 2026-9", "in tank 512"); else the product's id, "list"
	 * for a fish of the Species list, or how it was found. One found by a
	 * near match only (a letter off) says "similar spelling" as well.
	 *
	 * @param {Object} item    A suggestion (Store::fish_search()).
	 * @param {Object} strings near (English fallback).
	 * @return {string}
	 */
	function suggestTag(item, strings) {
		var it = item || {};
		var near = it.match === 'near';
		var tag;
		if (it.where) {
			tag = String(it.where);
		} else {
			tag = it.product_id ? '#' + it.product_id : ((it.match === 'species' || (near && it.species_id)) ? 'list' : (near ? '' : (it.match || '')));
			if (it.species_id && it.product_id) {
				tag += ' · list';
			}
		}
		if (near) {
			tag += (tag ? ' · ' : '') + ((strings && strings.near) || 'similar spelling');
		}
		return tag;
	}

	/**
	 * Where a suggestion list opens (pure): under its input, unless the box
	 * that clips it (a table's sideways-scrolling wrapper) has no room for
	 * it there and more above — then above. When the side it opens on is
	 * still too short, the list is made that tall (it scrolls inside), so
	 * no fish in it is ever out of reach.
	 *
	 * @param {number} height The height of the list's items (px).
	 * @param {number} below  Room under the input inside the clipping box (px).
	 * @param {number} above  Room over the input inside the clipping box (px).
	 * @param {number} chrome The list's own gap, padding and border, top and bottom together (px).
	 * @return {{up: boolean, maxHeight: (number|null)}} maxHeight (of the items) null = as the stylesheet says.
	 */
	function suggestPlace(height, below, above, chrome) {
		var need = height + (chrome || 0);
		var up = need > below && above > below;
		var room = up ? above : below;
		return { up: up, maxHeight: need > room ? Math.max(40, Math.floor(room - (chrome || 0))) : null };
	}

	/**
	 * Puts an open suggestion list where it can be seen whole: the nearest
	 * box around it that cuts off what overflows it sets the room
	 * (suggestPlace()). Nothing else on the page moves.
	 */
	function placeSuggest($list, $input) {
		var list = $list[0];
		var box = null;
		for (var el = list.parentElement; el && el !== root.document.body; el = el.parentElement) {
			var cs = root.getComputedStyle(el);
			if (cs.overflowY !== 'visible' || cs.overflowX !== 'visible') {
				box = el;
				break;
			}
		}
		if (!box) {
			return;
		}
		var b = box.getBoundingClientRect();
		var top = b.top + box.clientTop;
		var i = $input[0].getBoundingClientRect();
		var place = suggestPlace($list.height(), top + box.clientHeight - i.bottom, i.top - top, $list.outerHeight(true) - $list.height());
		$list.toggleClass('fh-cr-suggest--up', place.up);
		if (place.maxHeight !== null) {
			$list.css('max-height', place.maxHeight + 'px');
		}
	}

	function renderSuggest($input, items, onPick, hint, op) {
		closeSuggest();
		var $list = $('<ul class="fh-cr-suggest"></ul>');
		if (!items.length) {
			$list.append($('<li class="fh-cr-suggest__empty"></li>').text(emptyText(op, i18n)));
		}
		items.forEach(function (item) {
			var $li = $('<li class="fh-cr-suggest__item"></li>');
			$li.append($('<strong></strong>').text(item.name || ''));
			if (item.sci) {
				$li.append(' ').append($('<em></em>').text(item.sci));
			}
			$li.append(' ').append($('<span class="fh-cr-sub fh-cr-sub--inline"></span>').text(suggestTag(item, i18n)));
			$li.on('mousedown', function (e) {
				e.preventDefault();
				onPick($input, item);
				closeSuggest();
			});
			$list.append($li);
		});
		if (hint) {
			// A product of that name the shop has outside the fish categories: said, not offered.
			$list.append($('<li class="fh-cr-suggest__empty fh-cr-suggest__hint"></li>').text(hint));
		}
		$input.after($list);
		placeSuggest($list, $input);
	}

	function attachSuggest($scope, selector, op, onPick) {
		var timer = null;
		$scope.on('input', selector, function () {
			var $input = $(this);
			var term = $.trim($input.val());
			root.clearTimeout(timer);
			if (term.length < 2) {
				closeSuggest();
				return;
			}
			timer = root.setTimeout(function () {
				$.post(ajaxUrl(), { action: 'fishotel_cleanroom_species', nonce: cfg.nonce, op: op, term: term })
					.done(function (res) {
						if (!res || !res.success || !$input.is(':focus')) {
							return;
						}
						renderSuggest($input, (res.data && res.data.items) || [], onPick, (res.data && res.data.hint) || '', op);
					});
			}, 220);
		});
		$scope.on('keydown', selector, function (e) {
			if (e.key === 'Escape') {
				closeSuggest();
			}
		});
		$scope.on('blur', selector, function () {
			root.setTimeout(closeSuggest, 150);
		});
	}

	$(function () {
		// Settings form.
		$('#fishotel-cleanroom-form').on('submit', function (e) {
			e.preventDefault();
			var $form = $(this);
			var $btn = $form.find('button[type="submit"]').prop('disabled', true);
			$.post(ajaxUrl(), $form.serialize())
				.done(function (res) {
					if (!res || !res.success) {
						fail(res);
						return;
					}
					var dropped = res.data && res.data.dropped && res.data.dropped.length;
					notice(dropped ? 'fishotel-misc-notice--warning' : 'fishotel-misc-notice--success', res.data.message || (i18n.saved || 'Saved.'));
					if (res.data.settings) {
						var s = res.data.settings;
						$form.find('[name="sale_ready_days"]').val(s.sale_ready_days);
						$form.find('[name="copper_floor"]').val(s.copper_floor);
						$form.find('[name="copper_target"]').val(s.copper_target);
						$form.find('[name="auto_confirm_seconds"]').val(s.auto_confirm_seconds);
						$form.find('[name="voice_enabled"]').prop('checked', !!s.voice_enabled);
						$form.find('[name="no_feed_on_ship_day"]').prop('checked', !!s.no_feed_on_ship_day);
						$form.find('[name="reserve_sold_fish"]').prop('checked', !!s.reserve_sold_fish);
					}
				})
				.fail(fail)
				.always(function () { $btn.prop('disabled', false); });
			return false;
		});

		/*
		 * The Day cell of a schedule editor (0.46.41; views/step-day.php), here
		 * and on a temporary tank's own schedule: only the boxes the choice uses
		 * are shown (the row's data-when), and "days after …" lists the steps
		 * above that row as they are named now.
		 */
		var stepUid = 0;

		function uidOf(row) {
			var $row = $(row);
			if (!$row.data('uid')) {
				$row.data('uid', 'r' + (++stepUid));
			}
			return $row.data('uid');
		}

		function refreshSteps($table) {
			var $rows = $table.find('tbody > tr');
			var rows = $rows.map(function () {
				return { uid: uidOf(this), label: $(this).find('[name$="[label]"], [data-field="label"]').val() || '' };
			}).get();
			$rows.each(function (at) {
				var $row = $(this);
				var when = $row.find('.fh-cr-stepday__how').val() || 'day';
				var $after = $row.find('.fh-cr-stepday__after');
				var known = $row.data('follows');
				if (typeof known === 'undefined') {
					var first = $after.val(); // As the page came: the place of the row it follows.
					known = first !== '' && first !== null && rows[first] ? rows[first].uid : '';
				}
				if (!known && when === 'after') {
					for (var i = at - 1; i >= 0 && !known; i--) {
						known = $.trim(rows[i].label) !== '' ? rows[i].uid : ''; // Nothing chosen yet: the step right above it.
					}
				}
				$row.data('follows', known);
				var offered = followOptions(rows, at, known, i18n);
				$after.empty();
				offered.options.forEach(function (option) {
					$after.append($('<option></option>').attr('value', option.value).text(option.text));
				});
				$after.val(offered.value);
				$row.attr('data-when', when);
				$row.attr('data-once', parseInt($row.find('[name$="[every]"], [data-field="every"]').val(), 10) > 0 ? '0' : '1'); // "days in all" says nothing of a step done once.
				// A box the choice does not use can hold anything: it is not sent, and never stops the save.
				$row.find('.fh-cr-stepday__part').each(function () {
					var $part = $(this);
					$part.find('input, select').prop('disabled', !$part.hasClass('fh-cr-stepday__part--' + when));
				});
			});
		}

		$(document).on('change', '.fh-cr-stepday__after', function () {
			var $table = $(this).closest('.fh-cr-steps');
			var row = $table.find('tbody > tr').get(parseInt(this.value, 10));
			$(this).closest('tr').data('follows', row ? uidOf(row) : '');
			refreshSteps($table);
		});

		$(document).on('change', '.fh-cr-stepday__how', function () {
			var $row = $(this).closest('tr');
			var $until = $row.find('[name$="[until]"], [data-field="until"]');
			$until.val(untilFor($row.attr('data-when') || 'day', this.value, $row.find('[name$="[day]"], [data-field="day"]').val(), $until.val()));
			refreshSteps($(this).closest('.fh-cr-steps')); // The focus stays: the arrow keys walk through the choices.
		});

		$(document).on('input', '.fh-cr-steps [name$="[label]"], .fh-cr-steps [data-field="label"], .fh-cr-steps [name$="[every]"], .fh-cr-steps [data-field="every"]', function () {
			refreshSteps($(this).closest('.fh-cr-steps'));
		});

		$(document).on('fhStepRows', '.fh-cr-steps', function () {
			refreshSteps($(this)); // A row was added or taken away (temp-tanks-admin.js).
		});

		$('.fh-cr-steps').each(function () {
			refreshSteps($(this));
		});

		// Protocol editor.
		var $protocol = $('#fishotel-cleanroom-protocol');
		var $weekLine = $protocol.find('.fh-cr-week-line');
		var $saidHere = $protocol.find('.fh-cr-protocol-said'); // What Save answered, by its button: the notice is far up the page.
		var weekAsk = 0;
		var weekTimer = null;

		function showLine(text, ok) {
			$weekLine.text(text || '').toggleClass('is-error', !ok);
		}

		/* What the rows mean in a real week, worked out by the server, as they stand now: nothing is saved. */
		function askWeek() {
			if (weekTimer) {
				root.clearTimeout(weekTimer);
			}
			$saidHere.text(''); // Something was changed since.
			// Read from the choices themselves: the rows' data-when is set by a handler that runs after this one.
			var ruled = $protocol.find('.fh-cr-stepday__how').filter(function () {
				return this.value === 'weekday' || this.value === 'after';
			});
			if (!ruled.length) {
				weekAsk++;
				showLine('', true);
				return;
			}
			weekTimer = root.setTimeout(function () {
				var mine = ++weekAsk;
				var fields = $protocol.serializeArray().map(function (field) {
					return field.name === 'op' ? { name: 'op', value: 'preview' } : field;
				});
				$.post(ajaxUrl(), fields).done(function (res) {
					if (mine === weekAsk && res && res.success && res.data) {
						showLine(res.data.line, !!res.data.ok);
					}
				});
			}, 350);
		}

		$protocol.on('input change', '.fh-cr-steps input, .fh-cr-steps select', askWeek);

		$protocol.on('input change', '[name="used_for"]', function () {
			$saidHere.text('');
		});

		function renumberRows() {
			$('#fh-cr-protocol-table tbody tr').each(function (row) {
				$(this).find('[name]').each(function () {
					this.name = renumber([this.name], row)[0];
				});
			});
			refreshSteps($('#fh-cr-protocol-table'));
		}

		$protocol.on('click', '.fh-cr-step-remove', function () {
			$(this).closest('tr').remove();
			renumberRows();
			askWeek();
		});

		$protocol.on('click', '.fh-cr-step-add', function () {
			var $rows = $('#fh-cr-protocol-table tbody tr');
			var $template = $rows.last();
			var $row;
			if ($template.length) {
				$row = $template.clone();
				$row.find('input[type="text"]').val('');
				$row.find('input[type="number"]').val('');
				$row.removeData('uid').removeData('follows').data('follows', '');
				$row.find('.fh-cr-stepday__how').val('day');
				$row.find('[name$="[day]"]').val(1);
				$row.find('[name$="[every]"]').val(0);
			} else {
				$row = $('<tr class="fh-cr-step" data-when="day">' +
					'<td><input type="text" class="fh-cr-input" name="steps[0][label]" maxlength="80"></td>' +
					'<td><select class="fh-cr-input" name="steps[0][kind]"><option value="feed">feed</option><option value="dose">dose</option><option value="test">test</option><option value="water_change">water change</option><option value="other" selected>other</option></select></td>' +
					'<td>' + ($protocol.find('template.fh-cr-step-day').html() || '<input type="number" class="fh-cr-input fh-cr-input--num" name="steps[0][day]" min="1" max="120" value="1">') + '</td>' +
					'<td><input type="number" class="fh-cr-input fh-cr-input--num" name="steps[0][every]" min="0" max="60" value="0"></td>' +
					'<td><input type="number" class="fh-cr-input fh-cr-input--num" name="steps[0][until]" min="1" max="120"><small class="fh-cr-stepday__until">' + (i18n.daysInAll || 'days in all') + '</small></td>' +
					'<td><select class="fh-cr-input" name="steps[0][where]"><option value="any">anywhere</option><option value="spa">Spa</option><option value="clean">Clean Room</option></select></td>' +
					'<td><input type="text" class="fh-cr-input" name="steps[0][note]" maxlength="200"></td>' +
					'<td><button type="button" class="button button-small fh-cr-step-remove">&times;</button></td>' +
					'</tr>');
			}
			$('#fh-cr-protocol-table tbody').append($row);
			renumberRows();
			$row.find('input[type="text"]').first().focus();
		});

		$protocol.on('submit', function (e) {
			e.preventDefault();
			renumberRows();
			$saidHere.text('');
			root.clearTimeout(weekTimer); // A box left by the press on Save asked for the line: Save answers now, nothing after it.
			weekAsk++;
			var $btn = $protocol.find('.fh-cr-protocol-save').prop('disabled', true);
			$.post(ajaxUrl(), $protocol.serialize())
				.done(function (res) {
					if (!res || !res.success) {
						fail(res);
						return;
					}
					weekAsk++;
					showLine(res.data.line, true);
					if (Array.isArray(res.data.runs)) {
						// How its medication runs are counted, as it is now saved.
						$protocol.find('.fh-cr-run-sentences').empty().append(res.data.runs.map(function (text) {
							return $('<p class="fh-cr-sub fh-cr-run-sentence"></p>').text(text);
						}));
					}
					$saidHere.removeClass('is-error').addClass('is-ok').text(res.data.message || (i18n.saved || 'Saved.'));
					notice('fishotel-misc-notice--success', res.data.message || (i18n.saved || 'Saved.'));
				})
				.fail(function (res) {
					fail(res);
					if (!staleReply(res)) {
						weekAsk++;
						showLine(failMessage(res), false); // Said beside the rows too: what is typed stays.
					}
				})
				.always(function () { $btn.prop('disabled', false); });
			return false;
		});

		/*
		 * The template operations (add / rename / delete / make default /
		 * reset): one post, then the page reloads on the template the server
		 * names so the picker, the editor and the layout's schedule selects
		 * agree. The picker itself just navigates.
		 */
		function templatePage(name) {
			var base = $protocol.data('page-url') || root.location.href.split('&template=')[0];
			return base + (base.indexOf('?') === -1 ? '?' : '&') + 'template=' + encodeURIComponent(name);
		}

		function templateOp(op, extra) {
			var fields = $.extend({ action: 'fishotel_cleanroom_protocol', _wpnonce: cfg.settingsNonce, op: op, template: $protocol.data('template') || '' }, extra || {});
			$protocol.find('.fh-cr-template-bar button').prop('disabled', true);
			$.post(ajaxUrl(), fields)
				.done(function (res) {
					if (!res || !res.success) {
						fail(res);
						$protocol.find('.fh-cr-template-bar button').prop('disabled', false);
						return;
					}
					notice('fishotel-misc-notice--success', (res.data && res.data.message) || (i18n.reloading || 'Saved. Reloading…'));
					root.setTimeout(function () { root.location.href = templatePage((res.data && res.data.template) || ''); }, 600);
				})
				.fail(function (res) {
					fail(res);
					$protocol.find('.fh-cr-template-bar button').prop('disabled', false);
				});
		}

		$protocol.on('change', '.fh-cr-template-pick', function () {
			root.location.href = templatePage(this.value);
		});

		$protocol.on('click', '.fh-cr-template-add', function () {
			var name = root.prompt(i18n.templateName || 'Name of the new template?', '');
			if (name === null || !$.trim(name)) {
				return;
			}
			templateOp('add', { name: $.trim(name) });
		});

		$protocol.on('click', '.fh-cr-template-rename', function () {
			var name = root.prompt(i18n.templateRename || 'New name?', $protocol.data('template') || '');
			if (name === null || !$.trim(name)) {
				return;
			}
			templateOp('rename', { name: $.trim(name) });
		});

		$protocol.on('click', '.fh-cr-template-default', function () {
			templateOp('make_default');
		});

		$protocol.on('click', '.fh-cr-template-delete', function () {
			if (!root.confirm(i18n.confirmTemplate || 'Delete this template? Buildings that run it go back to the default.')) {
				return;
			}
			templateOp('delete');
		});

		$protocol.on('click', '.fh-cr-protocol-reset', function () {
			if (!root.confirm(i18n.confirmReset || 'Reset?')) {
				return;
			}
			templateOp('reset');
		});

		/*
		 * Missed steps in quarantine (0.46.39): the tick (the bath and the
		 * move wait for late medication runs) is saved as it changes;
		 * "Count missed steps from today" asks first, then says what it did
		 * and the day it counts from, in place.
		 */
		var $missed = $('#fishotel-cleanroom-missed');

		function missedPost(fields, $status, then) {
			$status.removeClass('is-error is-ok').text('…');
			$.post(ajaxUrl(), $.extend({ action: 'fishotel_cleanroom_missed', _wpnonce: cfg.settingsNonce }, fields))
				.done(function (res) {
					if (!res || !res.success) {
						$status.addClass('is-error').text(res && res.data && res.data.message ? res.data.message : (i18n.error || 'Something went wrong. Please try again.'));
						return;
					}
					$status.addClass('is-ok').text(res.data && res.data.message ? res.data.message : (i18n.saved || 'Saved.'));
					if (then) {
						then(res.data || {});
					}
				})
				.fail(function (xhr) {
					var data = xhr && xhr.responseJSON && xhr.responseJSON.data;
					$status.addClass('is-error').text(data && data.message ? data.message : (i18n.error || 'Something went wrong. Please try again.'));
				});
		}

		$missed.on('change', '.fh-cr-finish-follows', function () {
			missedPost({ op: 'finish', on: this.checked ? '1' : '0' }, $missed.find('.fh-cr-missed-status'));
		});

		$missed.on('click', '.fh-cr-missed-reset', function () {
			if (!root.confirm(i18n.confirmMissedReset || 'Count missed steps from today? The red lines of the days before today leave the list. Nothing else changes: a medication run that is late or broken stays late or broken, its doses stay as they are logged, the bath and the move stay where the run put them, and fish whose QT has not started stay on the list until it starts.')) {
				return;
			}
			missedPost({ op: 'reset' }, $missed.find('.fh-cr-missed-status'), function (data) {
				// The day it counts from, said in place: the answer stays on the screen to be read (no reload).
				if (data && data.from_text) {
					$missed.find('.fh-cr-missed-from').text(data.from_text);
				}
			});
		});

		// Box rates editor.
		var $rates = $('#fishotel-cleanroom-box-rates');

		function renumberRates() {
			$('#fh-cr-box-rates-table tbody tr').each(function (row) {
				$(this).find('[name]').each(function () {
					this.name = renumber([this.name], row, 'rates')[0];
				});
			});
		}

		$rates.on('click', '.fh-cr-rate-remove', function () {
			$(this).closest('tr').remove();
			renumberRates();
		});

		$rates.on('click', '.fh-cr-rate-add', function () {
			var $row = $('<tr class="fh-cr-rate">' +
				'<td><input type="text" class="fh-cr-input" name="rates[0][supplier]" maxlength="80"></td>' +
				'<td><input type="text" class="fh-cr-input" name="rates[0][origin]" maxlength="80"></td>' +
				'<td><input type="number" step="0.01" min="0" class="fh-cr-input fh-cr-input--num" name="rates[0][per_box]" value="0.00"></td>' +
				'<td><input type="number" step="0.01" min="0" class="fh-cr-input fh-cr-input--num" name="rates[0][reox]" value="0.00"></td>' +
				'<td><button type="button" class="button button-small fh-cr-rate-remove">&times;</button></td>' +
				'</tr>');
			$('#fh-cr-box-rates-table tbody').append($row);
			renumberRates();
			$row.find('input').first().focus();
		});

		$rates.on('submit', function (e) {
			e.preventDefault();
			renumberRates();
			var $btn = $rates.find('.fh-cr-box-rates-save').prop('disabled', true);
			$.post(ajaxUrl(), $rates.serialize())
				.done(function (res) {
					if (!res || !res.success) {
						fail(res);
						return;
					}
					notice('fishotel-misc-notice--success', res.data.message || (i18n.saved || 'Saved.'));
					cfg.boxRates = res.data.rates || [];
				})
				.fail(fail)
				.always(function () { $btn.prop('disabled', false); });
			return false;
		});

		// Settings → Sizes: which attribute is the size, or the plain list.
		$('#fishotel-cleanroom-sizes').on('submit', function (e) {
			e.preventDefault();
			var $form = $(this);
			var $btn = $form.find('.fh-cr-sizes-save').prop('disabled', true);
			$.post(ajaxUrl(), $form.serialize())
				.done(function (res) {
					if (!res || !res.success) {
						fail(res);
						return;
					}
					notice('fishotel-misc-notice--success', (res.data && res.data.message) || (i18n.saved || 'Saved.'));
					root.setTimeout(function () { root.location.reload(); }, 900);
				})
				.fail(fail)
				.always(function () { $btn.prop('disabled', false); });
			return false;
		});

		// Settings → Box shares: change one remembered percent per fish, or forget the row.
		function sharePost($row, fields, done) {
			fields.action = 'fishotel_cleanroom_box_share';
			fields._wpnonce = cfg.settingsNonce;
			fields.id = $row.data('share');
			var $buttons = $row.find('button').prop('disabled', true);
			$.post(ajaxUrl(), fields)
				.done(function (res) {
					if (!res || !res.success) {
						fail(res);
						return;
					}
					notice('fishotel-misc-notice--success', (res.data && res.data.message) || (i18n.saved || 'Saved.'));
					done(res.data || {});
				})
				.fail(fail)
				.always(function () { $buttons.prop('disabled', false); });
		}

		$(document).on('click', '.fh-cr-share-save', function () {
			var $row = $(this).closest('tr');
			sharePost($row, { op: 'save', pct_per_fish: $row.find('.fh-cr-share-value').val() }, function (data) {
				if (data.value) {
					$row.find('.fh-cr-share-value').val(data.value);
				}
			});
		});

		$(document).on('click', '.fh-cr-share-delete', function () {
			var $row = $(this).closest('tr');
			if (!root.confirm(i18n.confirmShare || 'Forget this remembered share?')) {
				return;
			}
			sharePost($row, { op: 'delete' }, function () { $row.remove(); });
		});

		// Layout editor (buildings / tanks).
		$(document).on('submit', '.fh-cr-layout-form', function (e) {
			e.preventDefault();
			var $form = $(this);
			var $status = $('.fh-cr-layout-status');
			var data = $form.serializeArray();
			data.push({ name: 'action', value: 'fishotel_cleanroom_layout' });
			data.push({ name: '_wpnonce', value: cfg.settingsNonce });
			data.push({ name: 'op', value: $form.data('op') });
			$form.find('button').prop('disabled', true);
			$.post(ajaxUrl(), $.param(data))
				.done(function (res) {
					if (!res || !res.success) {
						$status.removeClass('is-ok').addClass('is-error').text((res && res.data && res.data.message) || (i18n.error || 'Something went wrong.'));
						return;
					}
					$status.removeClass('is-error').addClass('is-ok').text((res.data && res.data.message) || (i18n.saved || 'Saved.'));
					if (String($form.data('op')).indexOf('_add') !== -1) {
						root.setTimeout(function () { root.location.reload(); }, 600);
					}
				})
				.fail(function (res) {
					$status.removeClass('is-ok').addClass('is-error').text((res && res.responseJSON && res.responseJSON.data && res.responseJSON.data.message) || (i18n.error || 'Something went wrong.'));
				})
				.always(function () { $form.find('button').prop('disabled', false); });
			return false;
		});

		// Aliases.
		$(document).on('click', '.fh-cr-alias-delete', function () {
			var $row = $(this).closest('tr');
			if (!root.confirm(i18n.confirmAlias || 'Forget this alias?')) {
				return;
			}
			$.post(ajaxUrl(), { action: 'fishotel_cleanroom_alias_delete', _wpnonce: cfg.settingsNonce, id: $row.data('alias') })
				.done(function (res) {
					if (!res || !res.success) {
						fail(res);
						return;
					}
					$row.remove();
				})
				.fail(fail);
		});

		// Stays tab: quick edits. One save at a time: from the moment a save is sent until the page has reloaded (or the refusal is shown), the row buttons do nothing — a key held down or a second click cannot send it again or open another question.
		var stayBusy = false;
		function stayPost(fields, $status) {
			if (stayBusy) {
				return;
			}
			stayBusy = true;
			fields.action = 'fishotel_cleanroom_stay';
			fields.nonce = cfg.nonce;
			$.post(ajaxUrl(), fields)
				.done(function (res) {
					if (!res || !res.success) {
						stayBusy = false;
						fail(res);
						return;
					}
					$status.removeClass('is-error').addClass('is-ok').text(i18n.reloading || 'Saved. Reloading…');
					root.setTimeout(function () { root.location.reload(); }, 600);
				})
				.fail(function (res) {
					stayBusy = false;
					fail(res);
				});
		}

		/*
		 * Move… (0.46.46): one box (views/move-box.php) for the tank
		 * number, how many (a group of more than one; all of them filled
		 * in) and why. Fewer than all is a split. What is wrong is said in
		 * the box, with nothing written; when the group changed since the
		 * page was loaded, the box goes on with the numbers as they are now.
		 */
		var moving = null; // { stay, live, tank, opener } of the open box.
		var $move = $('#fh-cr-move');

		function moveSay(text, field) {
			$move.find('.fh-cr-move__said').text(text || '');
			$move.find('.fh-cr-move__tank, .fh-cr-move__qty').removeAttr('aria-invalid');
			if (field) {
				$move.find('.fh-cr-move__' + field).attr('aria-invalid', 'true').trigger('focus').trigger('select');
			}
		}

		function moveShow() {
			$move.find('.fh-cr-move__now').text(moving.tank ? fmt(i18n.moveFrom || 'In Tank %d now.', String(moving.tank)) : '');
			$move.find('.fh-cr-move__of').text(fmt(i18n.moveOf || '(of %d)', String(moving.live)));
			$move.find('.fh-cr-move__many').prop('hidden', moving.live < 2);
			$move.find('.fh-cr-move__qty').val(String(moving.live));
		}

		function openMove(opener, stayId, live) {
			clearNotice();
			moving = { stay: stayId, live: live, tank: parseInt($(opener).attr('data-tank'), 10) || 0, opener: opener };
			$move.find('.fh-cr-move__title').text(fmt(i18n.moveTitle || 'Move %s', String($(opener).attr('data-name') || '')));
			$move.find('.fh-cr-move__tank, .fh-cr-move__why').val('');
			moveSay('');
			moveShow();
			$move[0].showModal();
			$move.find('.fh-cr-move__tank').trigger('focus');
		}

		function moveBusy(on) {
			stayBusy = on;
			$move.find('button').prop('disabled', on);
		}

		$move.on('submit', '.fh-cr-move__form', function (e) {
			e.preventDefault();
			if (stayBusy || !moving) {
				return; // One press is one move.
			}
			var read = moveFields(moving, {
				tank: $move.find('.fh-cr-move__tank').val(),
				qty: $move.find('.fh-cr-move__qty').val(),
				why: $move.find('.fh-cr-move__why').val()
			}, i18n);
			if (read.error) {
				moveSay(read.error, read.field);
				return;
			}
			function notMoved(res) {
				if (!moving) {
					// The browser closed the box all the same (Escape three times): the top of the page says it, in
					// sight and until the next press, and the buttons work again.
					moveBusy(false);
					notice('fishotel-misc-notice--error', failMessage(res), true);
					if (staleReply(res)) {
						askNonces();
					}
					return;
				}
				var data = (res && res.data) || (res && res.responseJSON && res.responseJSON.data) || {};
				var typed = $move.find('.fh-cr-move__qty').val();
				var fewer = data.now && data.now.live !== moving.live;
				if (data.now) {
					moving.live = data.now.live;
					moving.tank = data.now.tank;
				}
				moveBusy(false);
				moveShow();
				if (!fewer) {
					$move.find('.fh-cr-move__qty').val(typed);
				}
				moveSay(failMessage(res), moving.live > 1 && data.field === 'qty' ? 'qty' : 'tank');
				if (staleReply(res)) {
					askNonces();
				}
			}
			moveSay('');
			moveBusy(true);
			$move.find('.fh-cr-move__now').text(i18n.moving || 'Moving…');
			$.post(ajaxUrl(), $.extend({ action: 'fishotel_cleanroom_stay', nonce: cfg.nonce }, read.fields))
				.done(function (res) {
					if (!res || !res.success) {
						notMoved(res);
						return;
					}
					// What moved and how many stayed: said here, and again on the reloaded tab.
					$move.find('.fh-cr-move__now').addClass('is-ok').text((res.data && res.data.message) || (i18n.saved || 'Saved.'));
					root.setTimeout(function () { root.location.reload(); }, 1200);
				})
				.fail(notMoved);
		});

		// A key held down is one press: its repeats send nothing.
		$move.on('keydown', function (e) {
			if (e.key === 'Enter' && e.originalEvent && e.originalEvent.repeat) {
				e.preventDefault();
			}
		});
		$move.on('click', '.fh-cr-move__cancel', function () { $move[0].close(); });
		// Escape closes it — but not while a move is on its way.
		$move.on('cancel', function (e) {
			if (stayBusy) {
				e.preventDefault();
			}
		});
		// A press on the dark around it closes it, as the pop-up calendar.
		$move.on('mousedown', function (e) {
			if (e.target === $move[0] && !stayBusy) {
				e.preventDefault();
				$move[0].close();
			}
		});
		$move.on('close', function () {
			if (moving && moving.opener) {
				moving.opener.focus();
			}
			moving = null;
		});

		$(document).on('click', '.fh-cr-act', function () {
			if (stayBusy) {
				return;
			}
			var $row = $(this).closest('tr');
			var op = $(this).data('op');
			var stayId = $row.data('stay');
			var live = parseInt($row.data('live'), 10) || 0;
			var $status = $('.fh-cr-status').first();
			var fields = { op: op, stay_id: stayId };

			if (op === 'loss' || op === 'sold') {
				var qty = root.prompt((i18n.howMany || 'How many?') + ' (1–' + live + ')', '1');
				if (qty === null) {
					return;
				}
				fields.qty = parseInt(qty, 10) || 0;
			} else if (op === 'count') {
				var count = root.prompt(i18n.howMany || 'How many?', String(live));
				if (count === null) {
					return;
				}
				fields.qty = parseInt(count, 10);
				if (fields.qty === 0 && !root.confirm(i18n.confirmZero || 'Close this group?')) {
					return;
				}
			} else if (op === 'clear' || op === 'ready') {
				// A date is picked on a pop-up calendar, never typed. Sale date…: it opens with the group's own date; empty when the batch has a date; else the suggestion (check-in + the setting). Nothing is saved until Save, and an unchanged date writes nothing. The "no date" button posts what an empty answer did: date ''.
				var ask = stayDateAsk(op, {
					name: $('#fh-cr-stay-' + stayId).find('strong').first().text(), // The buttons stand in a row of their own, under the fish's (0.46.46).
					cleared: String($(this).attr('data-cleared') || ''),
					value: String($(this).attr('data-default') || ''),
					batch: String($(this).attr('data-batch') || ''),
					today: String(cfg.today || ''),
					min: String(cfg.saleMin || ''),
					max: String(cfg.saleMax || '')
				}, i18n);
				ask.opener = this;
				ask.onSave = function (ymd) {
					fields.date = ymd; // YYYY-MM-DD, as the server stores it.
					stayPost(fields, $status);
				};
				ask.onClear = function () {
					fields.date = '';
					stayPost(fields, $status);
				};
				dates.ask(ask);
				return;
			} else if (op === 'move') {
				openMove(this, stayId, live);
				return;
			}
			stayPost(fields, $status);
		});

		// Fish groups tab: bulk edit of the Ready to ship day. Tick the groups (or "Tick all shown"), pick the day on
		// the native date input, Set: one request, one message (how many were set, which were not and why). Each
		// group gets exactly what Ready to ship… gives one group, with its own History entry and Undo.
		function bulkTicked() {
			return $('.fh-cr-tick__box:checked').map(function () { return this.value; }).get();
		}
		function bulkRefresh() {
			var $boxes = $('.fh-cr-tick__box');
			var ticked = $boxes.filter(':checked').length;
			$('.fh-cr-bulk__count').text(bulkCountText(ticked, i18n, cfg.bulkMax)).toggleClass('is-error', (parseInt(cfg.bulkMax, 10) || 0) > 0 && ticked > cfg.bulkMax);
			$('.fh-cr-bulk__all').prop('checked', $boxes.length > 0 && ticked === $boxes.length).prop('indeterminate', ticked > 0 && ticked < $boxes.length);
			$('.fh-cr-bulk__set').prop('disabled', stayBusy || !bulkReadyFields(bulkTicked(), $('.fh-cr-bulk__date').val(), cfg.nonce, cfg.bulkMax));
		}
		$(document).on('change', '.fh-cr-bulk__all', function () {
			$('.fh-cr-tick__box').prop('checked', this.checked);
			bulkRefresh();
		});
		$(document).on('change', '.fh-cr-tick__box', bulkRefresh);
		$(document).on('change input', '.fh-cr-bulk__date', bulkRefresh);
		$(document).on('click', '.fh-cr-bulk__set', function () {
			var $status = $('.fh-cr-bulk__status');
			var fields = bulkReadyFields(bulkTicked(), $('.fh-cr-bulk__date').val(), cfg.nonce, cfg.bulkMax);
			if (stayBusy || !fields) {
				return;
			}
			stayBusy = true;
			$(this).prop('disabled', true);
			$status.removeClass('is-error is-ok').text(i18n.bulkSaving || 'Setting…');
			$.post(ajaxUrl(), fields)
				.done(function (res) {
					var data = (res && res.data) || {};
					if (!res || !res.success) {
						stayBusy = false;
						$status.addClass('is-error').text(data.message || (i18n.error || 'Something went wrong.'));
						bulkRefresh();
						return;
					}
					$status.addClass('is-ok').text(data.message || (i18n.saved || 'Saved.'));
					if ((parseInt(data.set, 10) || 0) > 0) {
						// The same words come back as the reloaded tab's notice.
						root.setTimeout(function () { root.location.reload(); }, 1500);
						return;
					}
					stayBusy = false;
					bulkRefresh();
				})
				.fail(function (res) {
					stayBusy = false;
					$status.addClass('is-error').text((res && res.responseJSON && res.responseJSON.data && res.responseJSON.data.message) || (i18n.error || 'Something went wrong.'));
					bulkRefresh();
				});
		});
		bulkRefresh();

		// Events tab: undo one event (a compensating event; refused a second time).
		$(document).on('click', '.fh-cr-undo', function () {
			var $row = $(this).closest('tr');
			var $status = $('.fh-cr-status').first();
			var ask = 'tie' === String($(this).attr('data-confirm') || '') ? i18n.tieUndoHistory : '';
			if (!root.confirm(ask || i18n.confirmUndo || 'Undo this event?')) {
				return;
			}
			$(this).prop('disabled', true);
			stayPost({ op: 'undo', stay_id: $row.data('stay'), event_id: $row.data('event') }, $status);
		});

		$(document).on('click', '.fh-cr-fields-toggle', function () {
			var stayId = $(this).closest('tr').data('stay');
			var $fields = $('.fh-cr-fields[data-stay="' + stayId + '"]');
			$fields.prop('hidden', !$fields.prop('hidden'));
		});

		// To do: "Start QT today" on a waiting line (0.46.36) — the groups listed start QT today; the list reloads.
		$(document).on('click', '.fh-cr-qt-today', function () {
			var $btn = $(this);
			if (!root.confirm(String($btn.attr('data-confirm') || 'Start QT today?'))) {
				return;
			}
			$btn.prop('disabled', true);
			$.post(ajaxUrl(), $btn.attr('data-early') ? { action: 'fishotel_cleanroom_qt_today', nonce: cfg.nonce, early_order: String($btn.attr('data-early')) } : { action: 'fishotel_cleanroom_qt_today', nonce: cfg.nonce, stays: String($btn.attr('data-stays') || '') })
				.done(function (res) {
					if (!res || !res.success) {
						fail(res);
						$btn.prop('disabled', false);
						return;
					}
					notice('fishotel-misc-notice--success', (res.data && res.data.message) || (i18n.saved || 'Saved.'));
					root.setTimeout(function () { root.location.reload(); }, 1500);
				})
				.fail(function (res) {
					fail(res);
					$btn.prop('disabled', false);
				});
		});

		// Fish groups → Edit (0.46.37): the QT start box follows the Received box typed beside it — the
		// server's limits (not before Received, at most 14 days after it) and what an empty box means.
		$(document).on('change', '.fh-cr-fields input[name="checkin_date"]', function () {
			var $tr = $(this).closest('tr');
			var $qt = $tr.find('input[name="qt_start_date"]');
			var day = String(this.value || '');
			if (!$qt.length || !/^\d{4}-\d{2}-\d{2}$/.test(day)) {
				return;
			}
			var max = addDays(day, parseInt($qt.attr('data-late'), 10) || QT_START_MAX_LATE);
			var ahead = String($qt.attr('data-ahead-max') || '');
			$qt.attr({ min: day, max: ahead && ahead < max ? ahead : max });
			$tr.find('.fh-cr-qtedit__hint').text(fmt(i18n.qtEmpty || 'Empty = the Received day (%s).', dates ? dates.us(day) : day));
		});

		$(document).on('click', '.fh-cr-fields-save', function () {
			var $tr = $(this).closest('tr');
			var $status = $('.fh-cr-status').first();
			var fields = { op: 'fields', stay_id: $tr.data('stay') };
			$tr.find('input, select').each(function () { fields[this.name] = this.value; });
			var note = $.trim(fields.note || '');
			delete fields.note;
			stayPost(fields, $status);
			if (note) {
				$.post(ajaxUrl(), { action: 'fishotel_cleanroom_stay', nonce: cfg.nonce, op: 'note', stay_id: $tr.data('stay'), note: note });
			}
		});

		$(document).on('click', '.fh-cr-release', function () {
			var $row = $(this).closest('tr');
			var $status = $('.fh-cr-status').first();
			$.post(ajaxUrl(), { action: 'fishotel_cleanroom_release', nonce: cfg.nonce, stay_id: $row.data('stay') })
				.done(function (res) {
					if (!res || !res.success) {
						fail(res);
						return;
					}
					$status.removeClass('is-error').addClass('is-ok').text(res.data.message || (i18n.saved || 'Saved.'));
					notice('fishotel-misc-notice--success', res.data.message || (i18n.saved || 'Saved.'));
				})
				.fail(fail);
		});

		/*
		 * Identify… / Correct the fish…: a panel under the stay (Stays tab)
		 * or the order line (order page) — the real fish from the species
		 * search (or a typed name), its size, or "still unknown" with what
		 * it looks like. One post; the server corrects the stay and its
		 * order line together, then the page reloads.
		 */
		var identifyLine = null; // Set by the order editor: saves the order first.

		function closeIdentify() {
			$('.fh-cr-identify').remove();
		}

		$(document).on('click', '.fh-cr-identify-open', function () {
			var template = root.document.getElementById('fh-cr-identify-template');
			var $btn = $(this);
			var $row = $btn.closest('tr');
			if (!template) {
				return;
			}
			var wasOpen = $row.next('.fh-cr-identify').length > 0;
			closeIdentify();
			if (wasOpen) {
				return; // A second click closes it.
			}
			var $panel = $(template.innerHTML);
			// The row's own size, also when it is no longer in the list.
			var slug = String($btn.attr('data-size') || '');
			var $size = $panel.find('.fh-cr-identify-size');
			var listed = $size.find('option').filter(function () { return this.value === slug; }).length > 0;
			if (slug && !listed) {
				$('<option></option>').val(slug).text(String($btn.attr('data-size-label') || slug) + ' (' + (i18n.notStandard || 'not a standard size') + ')').appendTo($size);
			}
			$size.val(slug);
			$panel.data('target', { stay: $btn.attr('data-stay') || '', line: $btn.attr('data-line') || '' });
			$panel.find('.fh-cr-identify-search').attr('placeholder', i18n.fishHint || '');
			// The Sci name box (0.46.38.1): only where a correction can write one (an order line, a group of one).
			if ($btn.attr('data-sci-box') === '1') {
				$panel.data('sci', {
					orig: String($btn.attr('data-sci') || ''),
					sent: String($btn.attr('data-sent-as') || ''),
					was: String($btn.attr('data-name') || $row.find('.fh-cr-species').val() || $row.find('strong').first().text() || ''),
					typed: false,
					pick: false,
					off: false,
					others: sciOthers($btn.attr('data-sci-others')), // A split group: the fish of its line's other groups (0.46.38.1).
					hidden: false,
					box: String($btn.attr('data-sci') || '')
				});
				$panel.find('.fh-cr-identify-sci').val(String($btn.attr('data-sci') || ''));
				sciShow($panel);
			} else {
				$panel.find('.fh-cr-identify__sci').remove();
			}
			$row.after($panel);
			$panel.find('.fh-cr-identify-search').focus();
		});

		/* The fish of a group's line's other groups, as the Fish groups tab gives them ([] = none, or not read). */
		function sciOthers(attr) {
			try {
				var list = JSON.parse(String(attr || '[]'));
				return Array.isArray(list) ? list.map(String) : [];
			} catch (e) {
				return [];
			}
		}

		/* The Sci name box and its "sent as" note as the panel's state says (0.46.38.1). */
		function sciShow($panel) {
			var st = $panel.data('sci');
			if (!st) {
				return;
			}
			var note = st.hidden ? '' : sentNote(st, $panel.find('.fh-cr-identify-sci').val());
			$panel.find('.fh-cr-identify__sent').prop('hidden', note === '').find('.fh-cr-identify__sent-text').text(note === '' ? '' : fmt(i18n.sentAs || 'sent as: %s', note));
		}

		/* The fish changed (typed, or picked from the list): the Sci name box follows unless the owner typed in it. */
		function sciFollow($panel, item) {
			var st = $panel.data('sci');
			if (!st) {
				return;
			}
			st.box = $panel.find('.fh-cr-identify-sci').val();
			var next = sciAfterFish(st, $panel.find('.fh-cr-identify-search').val(), item || null);
			st.pick = next.pick;
			st.typed = next.typed;
			st.box = next.box;
			$panel.find('.fh-cr-identify-sci').val(next.box);
			// A split group becoming another fish keeps no Sci name of its own: no box, a short note instead (0.46.38.1).
			st.hidden = sciBoxHidden(st, $panel.find('.fh-cr-identify-search').val(), item || null);
			$panel.find('.fh-cr-identify__sci-box').prop('hidden', st.hidden);
			$panel.find('.fh-cr-identify__sci-none').prop('hidden', !st.hidden);
			sciShow($panel);
		}

		$(document).on('input', '.fh-cr-identify-sci', function () {
			var $panel = $(this).closest('.fh-cr-identify');
			var st = $panel.data('sci');
			if (st) {
				st.typed = true; // The owner's own text: stored as typed.
				st.pick = false;
			}
			sciShow($panel);
		});
		$(document).on('click', '.fh-cr-identify-sent-use', function () {
			var $panel = $(this).closest('.fh-cr-identify');
			var st = $panel.data('sci');
			if (st) {
				$panel.find('.fh-cr-identify-sci').val(sentNote(st, ''));
				st.typed = true;
				st.pick = false;
			}
			sciShow($panel);
		});
		$(document).on('click', '.fh-cr-identify-sent-off', function () {
			var $panel = $(this).closest('.fh-cr-identify');
			var st = $panel.data('sci');
			if (st) {
				st.off = true;
			}
			sciShow($panel);
		});

		$(document).on('click', '.fh-cr-identify-cancel', closeIdentify);

		// A picked suggestion carries its product; typing after it drops the pick.
		$(document).on('input', '.fh-cr-identify-search', function () {
			var $panel = $(this).closest('.fh-cr-identify');
			var picked = $panel.data('picked');
			if (picked && picked.name !== this.value) {
				$panel.removeData('picked');
			}
			sciFollow($panel, null);
		});

		// Enter saves the panel (on the order page it would otherwise submit the order form).
		$(document).on('keydown', '.fh-cr-identify-search', function (e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				$(this).closest('.fh-cr-identify').find('.fh-cr-identify-save').trigger('click');
			}
		});

		$(document).on('change', '.fh-cr-identify-unknown', function () {
			$(this).closest('.fh-cr-identify').find('.fh-cr-identify-search').attr('placeholder', this.checked ? (i18n.unknownHint || '') : (i18n.fishHint || ''));
			// Still unknown (??): no scientific name, as before (0.46.38.1: the box says so by being off).
			$(this).closest('.fh-cr-identify').find('.fh-cr-identify-sci').prop('disabled', this.checked);
		});

		attachSuggest($(document), '.fh-cr-identify-search', 'suggest', function ($input, item) {
			$input.val(item.name || '');
			var $panel = $input.closest('.fh-cr-identify');
			$panel.data('picked', { name: item.name || '', product_id: item.product_id || 0 });
			sciFollow($panel, item); // The scientific name the list shows goes into the box.
		});

		$(document).on('click', '.fh-cr-identify-save', function () {
			var $panel = $(this).closest('.fh-cr-identify');
			var $buttons = $panel.find('button');
			var target = $panel.data('target') || {};
			var picked = $panel.data('picked');
			var text = $.trim($panel.find('.fh-cr-identify-search').val());
			var unknown = $panel.find('.fh-cr-identify-unknown').prop('checked');
			var sciState = $panel.data('sci');
			if (!text && !unknown && sciState && sciState.typed && $.trim(sciState.was)) {
				text = $.trim(sciState.was); // Only the Sci name was changed ("Use it", or typed): the fish stays what it is.
			}
			if (!text && !unknown) {
				notice('fishotel-misc-notice--warning', i18n.whichFish || 'Which fish?');
				return;
			}
			var fields = {
				species: text,
				product_id: picked && picked.name === text ? picked.product_id : 0,
				size: $panel.find('.fh-cr-identify-size').val() || '',
				unknown: unknown ? 1 : 0
			};
			var sci = $panel.data('sci');
			if (sci && !sci.hidden) { // A hidden box (a split group of another fish, 0.46.38.1) posts nothing: there is nothing to store.
				// What the Sci name box holds is what is stored: typed, or worked out again by the server for a picked fish.
				fields.sci_name = String($panel.find('.fh-cr-identify-sci').val() || '');
				fields.sci_typed = sci.typed ? 1 : 0;
				fields.sci_pick = sci.pick && picked && picked.name === text ? 1 : 0;
				fields.sci_sent_off = sci.off ? 1 : 0;
			}
			function done(res) {
				if (!res || !res.success) {
					fail(res);
					$buttons.prop('disabled', false);
					return;
				}
				notice('fishotel-misc-notice--success', (res.data && res.data.message) || (i18n.saved || 'Saved.'));
				$('.fh-cr-status').first().removeClass('is-error').addClass('is-ok').text(i18n.reloading || 'Saved. Reloading…');
				if (target.line && typeof cfg.rememberPlace === 'function') {
					cfg.rememberPlace(target.line); // The reloaded order opens at this line again (0.46.38.1).
				}
				root.setTimeout(function () { root.location.reload(); }, 1200);
			}
			function failed(res) {
				if (res) {
					fail(res); // null: the order save before it was refused and said why.
				}
				$buttons.prop('disabled', false);
			}
			$buttons.prop('disabled', true);
			if (target.line && identifyLine) {
				fields.line_id = target.line;
				identifyLine(fields, done, failed);
				return;
			}
			fields.action = 'fishotel_cleanroom_stay';
			fields.nonce = cfg.nonce;
			fields.op = 'identify';
			fields.stay_id = target.stay;
			$.post(ajaxUrl(), fields).done(done).fail(failed);
		});

		// The order editor.
		var $order = $('#fh-cr-order');
		if ($order.length) {
			var $lines = $('#fh-cr-lines tbody');
			var $orderStatus = $order.find('.fh-cr-status').first();
			var $boxes = $('#fh-cr-boxes');
			var boxStrings = i18n.box || {};
			var boxShares = [];
			try {
				boxShares = JSON.parse($boxes.attr('data-shares') || '[]') || [];
			} catch (err) {
				boxShares = [];
			}

			/* One row of the grid as the box helpers read it. */
			function lineOf($row) {
				var $received = $row.find('input[name$="[qty_received]"]');
				return {
					species_id: $row.find('input[name$="[species_id]"]').val(),
					species: $row.find('.fh-cr-species').val(),
					size_slug: $row.find('select[name$="[size_slug]"]').val() || '',
					qty_ordered: $row.find('input[name$="[qty_ordered]"]').val(),
					qty_received: $received.length ? $received.val() : $row.find('[data-received]').attr('data-received'),
					box_no: $row.find('input[name$="[box_no]"]').val(),
					box_pct: $row.find('input[name$="[box_pct]"]').val()
				};
			}

			/*
			 * The Boxes card, the percent total under the column, the "How
			 * full" line and the "suggested N%" chips — recalculated from the
			 * form as it stands (the server renders the same on load).
			 */
			function refreshBoxes() {
				if (!$boxes.length) {
					return;
				}
				var $rows = $lines.find('tr.fh-cr-line');
				var lines = $rows.map(function () { return lineOf($(this)); }).get();
				var summary = boxSummary(lines, $order.find('[name="boxes"]').val());
				var bag = $order.attr('data-mode') === 'bag';

				var $list = $boxes.find('[data-box="rows"]').empty();
				boxSummaryRows(summary, boxStrings).forEach(function (row) {
					$('<span class="fh-cr-chip"></span>').addClass('fh-cr-chip--box-' + row.state).text(row.text).appendTo($list);
					$list.append(' ');
				});
				$boxes.find('[data-box="total"]').text(boxTotalText(summary, boxStrings));
				$order.find('[data-box="pct_total"]').text(summary.lines > 0 ? num(summary.pct_total) + '%' : '');

				var status = String($order.find('[name="status"]').val() || '');
				var $full = $boxes.find('[data-box="how_full"]');
				if (status === 'draft' || status === 'ordered') {
					$full.prop('hidden', false).text(howFullText(howFull(lines, boxShares), boxStrings));
				} else {
					$full.prop('hidden', true).text('');
				}

				$rows.each(function (i) {
					var $hint = $(this).find('.fh-cr-pct-hint').empty();
					var suggestion = bag ? null : suggestFor(boxShares, lines[i]);
					if (suggestion) {
						$('<button type="button" class="button-link fh-cr-suggest-pct"></button>')
							.attr('data-pct', num(suggestion.pct))
							.text(suggestText(suggestion, boxStrings))
							.appendTo($hint);
					}
				});
			}

			/* The remembered shares belong to a supplier + origin: fetch them again when either changes. */
			function loadShares() {
				$.post(ajaxUrl(), {
					action: 'fishotel_cleanroom_order',
					nonce: cfg.nonce,
					op: 'shares',
					supplier: $order.find('[name="supplier"]').val(),
					origin: $order.find('[name="origin"]').val()
				}).done(function (res) {
					if (res && res.success && res.data && Array.isArray(res.data.shares)) {
						boxShares = res.data.shares;
						refreshBoxes();
					}
				});
			}

			// A species picked from the list carries its species-list id; a name typed over it is
			// another fish, so the id goes (picking again sets it again).
			$order.on('input', '.fh-cr-species', function () {
				var $tr = $(this).closest('tr');
				$tr.find('input[name$="[species_id]"]').val('');
				// Another fish may have a product: the "no product yet" tag goes until the next Save says.
				$tr.find('[data-f="no_product"]').text('');
			});

			// The "??" box: an unknown fish reads "??" and what it looks like; unticked, the mark goes.
			$order.on('change', 'input[name$="[needs_id]"]', function () {
				var $tr = $(this).closest('tr');
				var $name = $tr.find('.fh-cr-species');
				$name.val(this.checked ? unknownName($name.val()) : knownName($name.val()));
				if (this.checked) {
					$tr.find('input[name$="[species_id]"]').val('');
				}
				$tr.toggleClass('is-unknown', this.checked);
				refreshBoxes();
			});

			$order.on('input change', 'input[name$="[box_pct]"], input[name$="[box_no]"], input[name$="[qty_ordered]"], input[name$="[qty_received]"], select[name$="[size_slug]"], .fh-cr-species, [name="boxes"], [name="status"]', refreshBoxes);
			$order.on('change', '[name="supplier"], [name="origin"]', loadShares);

			// "Move this address to the forum thread link": the one address in the Notes goes into the
			// link's box, the other words stay. Nothing is saved until Save.
			$order.on('click', '.fh-cr-forum-move', function () {
				var $notes = $order.find('[name="notes"]');
				var $link = $order.find('[name="forum_url"]');
				var $said = $(this).siblings('.fh-cr-forum__said');
				var moved = notesAddress($notes.val());
				if (!moved.address) {
					$said.text(i18n.forumNone || 'The Notes do not hold exactly one web address any more.');
					return;
				}
				if ($.trim($link.val()) !== '') {
					$said.text(i18n.forumFilled || 'The forum thread link is filled in already: empty it first.');
					return;
				}
				$link.val(moved.address).trigger('input');
				$notes.val(moved.rest).trigger('input');
				$(this).prop('disabled', true);
				$said.text(i18n.forumMoved || 'Moved. Press Save to keep it.');
			});

			// The Cost box reads as money: "12.3" becomes "$12.30" when the box is left. A text that is no
			// amount stays as typed (the Save names it); nothing is saved until Save.
			$order.on('blur', '.fh-cr-input--cost', function () {
				var read = costIn(this.value);
				if (read.state === 'ok') {
					var shown = dollars(read.value);
					if (shown !== this.value) {
						this.value = shown;
					}
				}
			});

			// A tap on "suggested N%" fills the percent; nothing is saved until Save.
			$order.on('click', '.fh-cr-suggest-pct', function () {
				$(this).closest('tr').find('input[name$="[box_pct]"]').val($(this).attr('data-pct')).trigger('input');
			});

			/* The line rows in LINE order (their numbers), wherever each is shown (0.46.38.1). */
			function lineRows() {
				var $rows = $lines.find('tr.fh-cr-line');
				var keys = $rows.map(function () {
					var m = /^lines\[([^\]]+)\]/.exec(String($(this).find('[name^="lines["]').first().attr('name') || ''));
					return { key: m ? m[1] : '' };
				}).get();
				return $(postOrder(keys).map(function (i) { return $rows[i]; }));
			}

			function renumberLines() {
				lineRows().each(function (row) {
					$(this).find('[name]').each(function () {
						this.name = renumber([this.name], row, 'lines')[0];
					});
					$(this).find('.fh-cr-line__num').text(row + 1);
				});
			}
			cfg.lineRows = lineRows; // The order editor (order-entry.js) reads the rows the same way.

			function fillFigures(fig, ids, seen, costs) {
				if (!fig) {
					return;
				}
				lineRows().each(function (i) {
					var f = (fig.lines || [])[i];
					var $row = $(this);
					if (costs) {
						// The price as saved ("$12.30") — never over a price typed while the Save was waiting.
						var $cost = $row.find('.fh-cr-input--cost');
						$cost.val(costAfterReply($cost.val(), $cost.data('fhPosted'), costs[i]));
					}
					if (ids && ids[i]) {
						$row.find('input[name$="[id]"]').val(ids[i]).end().attr('data-line', ids[i]);
					}
					if (seen && typeof seen[i] === 'string') {
						// The token the server hands back: the line as saved (this page's own save does not
						// make it stale) — or the row's own token when it kept a fish corrected elsewhere.
						$row.find('input[name$="[seen]"]').val(seen[i]);
					}
					if (!f) {
						return;
					}
					Object.keys(f).forEach(function (key) {
						$row.find('[data-f="' + key + '"]').text(f[key]);
					});
					$row.find('.fh-cr-worth').toggleClass('is-yes', !!f.worth_flag);
					// The shop price: where it came from, and whether the line has one at all.
					$row.find('[data-f="shop_price"]').attr('title', f.shop_note || '');
					$row.find('.fh-cr-shop').toggleClass('is-typed', f.shop_from === 'typed');
					$row.find('.fh-cr-shop, .fh-cr-priced').toggleClass('is-none', !f.priced);
					$row.find('input[name$="[per_box]"]').attr('placeholder', f.per_box_used || '');
				});
				Object.keys(fig.order || {}).forEach(function (key) {
					$order.find('[data-t="' + key + '"]').text(fig.order[key]);
				});
				$order.find('[data-t="up_down"]').removeClass('fh-cr-up fh-cr-down').addClass('fh-cr-' + (fig.order.up_down_flag || 'up'));
				// The Numbers panel's line about the fish without a shop price; the worth-it rule on its column.
				$order.find('[data-t="no_price"]').prop('hidden', !(fig.order && fig.order.no_price));
				$order.find('[data-rule="worth_rule"]').attr('title', (fig.order && fig.order.worth_rule) || '');
			}

			/*
			 * Typing is never lost quietly (0.46.35): what the order form and the Ready to ship day held
			 * when the page was drawn (or last saved) is kept; leaving or reloading the page with
			 * something else typed asks the browser's own "Leave this page?" first — never after a
			 * successful Save, Add lines or Check in, and not for the Ready to ship card's own Save.
			 */
			var $saleDate = $('#fh-cr-sale-date');
			var watch = { saved: '', saleSaved: '', leaving: false, saleSubmitting: false };
			function snapNow() {
				return formSnapshot($order.serializeArray());
			}
			function markSaved() {
				watch.saved = snapNow();
			}
			root.setTimeout(function () {
				// After the page's own scripts filled what they fill on load.
				markSaved();
				watch.saleSaved = $saleDate.length ? String($saleDate.val() || '') : '';
			}, 0);
			cfg.leaveOk = function () {
				watch.leaving = true;
			};
			$('#fh-cr-sale-form').on('submit', function () {
				watch.saleSubmitting = true;
			});
			function qtTyped() {
				// Start QT late ticked or unticked and not kept by a Save (0.46.38), or a day typed on the QT start card (0.46.36).
				var typed = qtLateTyped($order.find('.fh-cr-qtlate-tick')[0], $order.find('.fh-cr-qtlate-date')[0]);
				typed = typed || ($order.find('.fh-cr-qtlate-tick').is(':checked') && $order.find('.fh-cr-where-box').filter(function () { return this.checked !== this.defaultChecked; }).length > 0);
				$('#fh-cr-qt-date, #fh-cr-qt-arrived').each(function () {
					typed = typed || String(this.value || '') !== String(this.defaultValue || '');
				});
				return typed;
			}
			function leaveState() {
				return { saved: watch.saved, now: snapNow(), saleSaved: watch.saleSaved, saleNow: $saleDate.length ? $saleDate.val() : '', leaving: watch.leaving, saleSubmitting: watch.saleSubmitting, qtTyped: qtTyped() };
			}
			$(root).on('beforeunload.fhCleanRoom', function (e) { return beforeLeave(e, leaveState()); });

			/**
			 * Save the order; done(data) runs after a successful save of an
			 * existing order (a new one redirects), failed() after a refused
			 * or failed one.
			 */
			function saveOrder(done, failed, then) {
				$lines.find('tr.fh-cr-line').not('.is-linked').each(function () {
					// A line without a species goes — unless it is ticked "??": an unknown fish needs no description.
					if (!$.trim($(this).find('.fh-cr-species').val()) && !$(this).find('input[name$="[needs_id]"]').prop('checked')) {
						$(this).next('tr.fh-cr-split-row').remove(); // Its split rows go with it.
						$(this).remove();
					}
				});
				renumberLines();
				var data = $order.serializeArray();
				// What this Save posts: typing that comes while it waits is not in it, and stays unsaved.
				var posted = formSnapshot(data);
				$lines.find('.fh-cr-input--cost').each(function () {
					$(this).data('fhPosted', this.value);
				});
				// Start QT late (0.46.38): its state goes with the Save whenever it is on the page (it has no name of its own).
				var qtPost = qtLatePost($order.find('.fh-cr-qtlate-tick')[0], $order.find('.fh-cr-qtlate-date')[0]);
				data = data.concat(qtPost.fields);
				var $where = $order.find('.fh-cr-where-box');
				data = data.concat(earlyWherePost($where.get(), $order.find('.fh-cr-where').attr('data-gen'))); // Where fish not counted yet are (0.46.42).
				data.push({ name: 'action', value: 'fishotel_cleanroom_order' });
				data.push({ name: 'nonce', value: cfg.nonce });
				data.push({ name: 'op', value: 'save' });
				if (then) {
					data.push({ name: 'then', value: then }); // Check in / Tie / Correct reload the page: what this Save says goes with it (0.46.37).
				}
				// Where the owner is (a field of the lines, e.g. Enter far down the page): a failed Save says so there too (0.46.38.1).
				var active = root.document.activeElement;
				var $near = active && $lines.has(active).length ? $(active).closest('td') : $();
				var $btn = $order.find('.fh-cr-order-save').prop('disabled', true);
				clearSaveFailed();
				$orderStatus.removeClass('is-error is-ok').text('…');
				$('.fh-cr-flash--save').remove(); // A new Save: the last one's notice goes.
				$('.fh-cr-qtlate-said').remove(); // …and the last Start QT late warning (round 2 of 0.46.38).
				clearNotice(); // …and a refusal that stayed (0.46.42).
				$.post(ajaxUrl(), $.param(packLines(data)))
					.done(function (res) {
						if (!res || !res.success) {
							saveFailed(res, $near);
							if (failed) {
								failed();
							}
							return;
						}
						var d = res.data || {};
						if (d.redirect) {
							watch.leaving = true; // Saved: the new order opens.
							root.location.href = d.redirect;
							return;
						}
						var atReply = snapNow();
						fillFigures(d.figures, d.line_ids, d.seen, d.costs);
						// What is on the page now is saved (the Ready to ship day has its own Save) — unless
						// something was typed while the Save was waiting: that is not saved, and leaving asks.
						watch.saved = savedAfterReply(posted, atReply, snapNow());
						// Start QT late as the answer left it: kept (or forgotten, unticked) is no longer typing (0.46.38).
						// Round 2: the tick also remembers the day kept for the order now (data-pending: what the next Save posts as drawn).
						qtLateAfterSave(d.qt_late, qtPost, $order.find('.fh-cr-qtlate-tick')[0], $order.find('.fh-cr-qtlate-date')[0]);
						if (!then && (d.qt_late === 'kept' || d.qt_late === 'forgotten')) { // (A Save that goes first for the check-in keeps nothing of them.)
							$where.each(function () { this.defaultChecked = this.checked; }); // Saved: leaving does not ask about them.
						}
						if (Array.isArray(d.shares)) {
							boxShares = d.shares; // What this save taught: the chips of the lines still without a percent follow.
						}
						refreshBoxes();
						if (d.status) {
							$order.find('.fh-cr-order__status').text(d.status).attr('class', 'fh-cr-badge fh-cr-order__status fh-cr-badge--order-' + d.status);
						}
						if (typeof d.can_checkin !== 'undefined') {
							// Received counts typed and saved: the check-in is offered without a reload.
							$order.find('.fh-cr-checkin').prop('disabled', !d.can_checkin);
						}
						// "Fish order saved." green as ever; a Start QT late warning apart, in the error style (round 2).
						var said = qtLateSaid(saveReply(d, i18n.saved || 'Saved.'), String(d.qt_late_note || ''));
						$orderStatus.addClass('is-ok').text(said.status);
						if (said.warning) {
							$('<span class="fh-cr-status is-error fh-cr-qtlate-said" role="alert"></span>').text(said.warning).insertAfter($orderStatus);
						}
						if (said.lasting) {
							// Shown like the page's other lasting notices (the flash under the tabs); it stays.
							$('<div class="fishotel-misc-notice fh-cr-flash fh-cr-flash--save fishotel-misc-notice--success" role="status"></div>')
								.text(said.lasting)
								.insertAfter($('.fh-cr-wrap .fh-cr-tabs').first());
						}
						// The page tidies itself as a reload would (0.46.38.1): split editors fold back, the lines
						// that did not come go to the bottom, the owner stays at the same line (order-entry.js).
						$order.trigger('fhcr:saved', [d]);
						// The page as the tidy left it is what is saved (the same rule: typing while the Save waited stays unsaved).
						watch.saved = savedAfterReply(posted, atReply, snapNow());
						if (done) {
							done(d);
						} else if (d.reload) {
							// A correction changed stays or what a label said, or a line kept a fish that was
							// corrected elsewhere after this page was loaded: show the lines as they are now.
							root.setTimeout(function () { root.location.reload(); }, 1200);
						}
					})
					.fail(function (res) {
						saveFailed(res, $near);
						if (failed) {
							failed();
						}
					})
					.always(function () { $btn.prop('disabled', false); });
			}

			/*
			 * A Save that did not go through (0.46.38.1): the status beside the
			 * Save button says so and stays — the notice at the top still comes
			 * and goes — and the same words stand in the line's cell where the
			 * owner was. Both go at the next Save or the next thing typed.
			 */
			function saveFailed(res, $where) {
				var text = saveFailedText(failMessage(res), i18n);
				$orderStatus.removeClass('is-ok').addClass('is-error').text(text);
				if ($where && $where.length) {
					$('<span class="fh-cr-status is-error fh-cr-save-failed-near" aria-hidden="true"></span>').text(text).appendTo($where.first());
				}
				fail(res);
			}
			function clearSaveFailed() {
				$order.find('.fh-cr-save-failed-near').remove();
				if ($orderStatus.hasClass('is-error')) {
					$orderStatus.removeClass('is-error').text('');
				}
			}
			$order.on('input', function () {
				if ($orderStatus.hasClass('is-error') || $order.find('.fh-cr-save-failed-near').length) {
					clearSaveFailed();
				}
			});

			$order.on('submit', function (e) {
				e.preventDefault();
				saveOrder();
				return false;
			});

			$order.on('change', '[name="cost_mode"]', function () {
				$order.attr('data-mode', this.value);
				refreshBoxes();
			});

			$order.on('click', '.fh-cr-line-add', function () {
				var template = root.document.getElementById('fh-cr-line-template');
				if (!template) {
					return;
				}
				var $row = $(template.innerHTML);
				var $gone = $lines.children('tr.fh-cr-gone-head');
				if ($gone.length) {
					$row.insertBefore($gone); // Where new lines go: above "Did not come" (0.46.38.1).
				} else {
					$lines.append($row);
				}
				renumberLines();
				$row.find('.fh-cr-species').focus();
			});

			$order.on('click', '.fh-cr-line-remove', function () {
				$(this).closest('tr').next('tr.fh-cr-split-row').remove(); // Its split rows go with it.
				$(this).closest('tr').remove();
				renumberLines();
				refreshBoxes();
			});

			$order.on('click', '.fh-cr-suggest-fees', function () {
				var value = suggestImportFees(cfg.boxRates || [], $order.find('[name="supplier"]').val(), $order.find('[name="origin"]').val(), $order.find('[name="boxes"]').val());
				if (value === null) {
					notice('fishotel-misc-notice--warning', i18n.noRate || 'No box rate.');
					return;
				}
				$order.find('[name="import_fees"]').val(value.toFixed(2)).trigger('change');
			});

			// "Check in received fish": when lines look like fish already standing in tanks (added by hand),
			// the guard box says so first; then the confirm names the Received day the check-in really uses.
			var $guard = $order.find('#fh-cr-guard');
			function guardButton() {
				var $btn = $guard.find('.fh-cr-guard-go');
				var names = [];
				try {
					names = JSON.parse(String($guard.attr('data-free') || '[]')) || [];
				} catch (e) {
					names = [];
				}
				$guard.find('.fh-cr-guard-different:checked').each(function () {
					names.push(String($(this).data('name') || ''));
				});
				$btn.text(guardGoText(names, i18n)).prop('disabled', names.length === 0);
			}
			$order.on('change', '.fh-cr-guard-different', guardButton);
			$order.on('click', '.fh-cr-guard-cancel', function () {
				$guard.prop('hidden', true);
			});
			$order.on('click', '.fh-cr-guard-panel', function () {
				$guard.prop('hidden', true);
				var panel = root.document.getElementById('fh-cr-tie');
				if (panel && panel.scrollIntoView) {
					panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
				}
			});
			$order.on('click', '.fh-cr-guard-go', function () {
				var different = $guard.find('.fh-cr-guard-different:checked').map(function () { return this.value; }).get();
				$guard.prop('hidden', true);
				doCheckin($order.find('.fh-cr-checkin'), different);
			});
			$order.on('click', '.fh-cr-checkin', function () {
				if ($guard.length) {
					guardButton();
					$guard.prop('hidden', false);
					if ($guard[0].scrollIntoView) {
						$guard[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
					}
					return;
				}
				doCheckin($(this), []);
			});
			/** A Ready to ship day typed and not saved: {date, nonce} (the card's own nonce), else null. */
			function saleTyped() {
				var sale = root.document.getElementById('fh-cr-sale-date');
				var saleNonce = $('#fh-cr-sale-form').find('[name="_wpnonce"]').val();
				if (sale && saleNonce && String(sale.value || '') !== String(sale.defaultValue || '')) {
					return { date: String(sale.value || ''), nonce: String(saleNonce) };
				}
				return null;
			}
			// Start QT late (0.46.36): the tick shows its date, filled and bounded by the Received day the check-in uses.
			var $qtLate = $order.find('.fh-cr-qtlate');
			function qtLateRefresh() {
				if (!$qtLate.length) {
					return;
				}
				var received = String($order.find('[name="received_date"]').val() || '');
				var win = qtWindow(received, cfg.today || '');
				var on = $qtLate.find('.fh-cr-qtlate-tick').is(':checked');
				var $date = $qtLate.find('.fh-cr-qtlate-date').attr({ min: win.min, max: win.max });
				$qtLate.find('.fh-cr-qtlate__day').prop('hidden', !on);
				$order.find('.fh-cr-where').prop('hidden', !on); // Where the fish are (0.46.42).
				if (on && !$date.val()) {
					$date.val(win.fill);
				}
				$qtLate.find('.fh-cr-qtlate-when').text(on ? qtWhen(String($date.val() || ''), qtWhenReceived(received, win.received, $order.find('.fh-cr-where').length > 0), i18n) : '');
				var other = String($qtLate.attr('data-other') || '');
				var show = dates ? dates.us : function (d) { return d; };
				var hint = '';
				if (other) {
					hint = fmt(i18n.qtLike || 'Like this order\'s other groups (QT starts %s).', show(other));
				} else if (!on && win.ago > 0) {
					hint = 1 === win.ago ? fmt(i18n.qtAgo1 || 'Received %s was 1 day ago. If QT started today, tick Start QT late.', show(win.received)) : fmt(i18n.qtAgo || 'Received %1$s was %2$d days ago. If QT started today, tick Start QT late.', show(win.received), win.ago);
				}
				$qtLate.find('.fh-cr-qtlate-hint').text(hint);
			}
			qtLateRefresh();
			$order.on('change', '.fh-cr-qtlate-tick, .fh-cr-qtlate-date, [name="received_date"]', qtLateRefresh);

			// The QT start card (0.46.36): each button one request (the page's own nonce, kept fresh by the heartbeat), then the page reloads.
			function qtCardPost(fields, $btn) {
				$btn.prop('disabled', true);
				clearNotice();
				$.post(ajaxUrl(), $.extend({ action: 'fishotel_cleanroom_order', nonce: cfg.nonce, order_id: $order.data('order') }, fields))
					.done(function (res) {
						if (!res || !res.success) {
							fail(res);
							$btn.prop('disabled', false);
							return;
						}
						watch.leaving = true; // Saved: the card shows it after the reload (the answer is on the page).
						root.location.reload();
					})
					.fail(function (res) {
						fail(res);
						$btn.prop('disabled', false);
					});
			}
			var show = dates ? dates.us : function (d) { return d; };
			// The QT of fish not counted yet (0.46.42): Stop, Take back, Run the QT now — then the page reloads on it.
			$order.on('click', '.fh-cr-early-act', function () {
				var question = String($(this).attr('data-confirm') || '');
				if (question && !root.confirm(question)) {
					return;
				}
				var where = $order.find('.fh-cr-where-box');
				qtCardPost({ op: String($(this).attr('data-op') || ''), early_gen: String($('#fh-cr-early').attr('data-gen') || '0'), early_where_save: where.length ? 1 : '', early_where: where.filter(':checked').map(function () { return this.value; }).get() }, $(this));
			});
			// The order's own Spa building is where its fish are, until the boxes say otherwise.
			$order.on('change', '.fh-cr-where-box', function () {
				$order.find('.fh-cr-where').attr('data-touched', '1');
			});
			$order.on('change', '[name="building_id"]', function () {
				var $boxes = $order.find('.fh-cr-where');
				if ($boxes.length && !$boxes.attr('data-touched') && !$qtLate.attr('data-running')) {
					var id = String($(this).val() || '');
					$boxes.find('.fh-cr-where-box').each(function () { this.checked = this.value === id; });
				}
			});
			$order.on('click', '.fh-cr-qt-set', function () {
				var day = String($('#fh-cr-qt-date').val() || '');
				if (!/^\d{4}-\d{2}-\d{2}$/.test(day)) {
					root.alert(i18n.qtPick || 'Pick a date.');
					return;
				}
				if (root.confirm(fmt(i18n.qtSetConfirm || 'Set the QT start to %s?', show(day)))) {
					qtCardPost({ op: 'qt_start', date: day }, $(this));
				}
			});
			$order.on('click', '.fh-cr-qt-same', function () {
				if (root.confirm(i18n.qtSameConfirm || 'Back to the Received day?')) {
					qtCardPost({ op: 'qt_start', date: '' }, $(this));
				}
			});
			$order.on('click', '.fh-cr-qt-finish', function () {
				qtCardPost({ op: 'qt_finish' }, $(this));
			});
			$order.on('click', '.fh-cr-qt-earlier', function () {
				var arrived = String($('#fh-cr-qt-arrived').val() || '');
				var received = String($order.find('[name="received_date"]').val() || '');
				if (!/^\d{4}-\d{2}-\d{2}$/.test(arrived)) {
					root.alert(i18n.qtPick || 'Pick a date.');
					return;
				}
				if (root.confirm(fmt(i18n.qtEarlierConfirm || 'Received %1$s; QT start %2$s?', show(arrived), show(received)))) {
					qtCardPost({ op: 'qt_received', arrived: arrived }, $(this));
				}
			});

			function doCheckin($button, different) {
				var received = String($order.find('[name="received_date"]').val() || '');
				var words = $.extend({}, i18n);
				if (!words.confirmCheckinOn) {
					words.confirmCheckinOn = words.confirmCheckinToday = words.confirmCheckinFuture = i18n.confirmCheckin || 'Check in?';
				}
				var qt = null;
				var running = String($qtLate.attr('data-running') || ''); // Its QT runs already (0.46.42).
				if (running && !$qtLate.find('.fh-cr-qtlate-tick').is(':checked')) {
					root.alert(i18n.earlyRuns || 'The QT of this order is running.'); // Unticked: not a way to stop it, and never dropped without a word.
					return;
				}
				if (running && !received) {
					root.alert(i18n.earlyReceived || 'Type the Received date and Save first.'); // The question below would say "received today".
					return;
				}
				if ($qtLate.length && $qtLate.find('.fh-cr-qtlate-tick').is(':checked')) {
					qt = { day: String($qtLate.find('.fh-cr-qtlate-date').val() || ''), dosing: String($qtLate.attr('data-dosing') || '') };
					var why = qtCheck(qt.day, received, cfg.today || '');
					if (why && !(running && qt.day === running)) {
						var win = qtWindow(received, cfg.today || '');
						root.alert(why === 'before' ? fmt(i18n.qtBefore || 'QT cannot start before %s.', dates ? dates.us(win.received) : win.received) : (why === 'late' ? (i18n.qtLate || 'Too late.') : (i18n.qtPick || 'Pick the day QT starts.')));
						return;
					}
					if (running && qt.day !== running && !root.confirm(fmt(i18n.earlyChange || 'The QT has run since %1$s. Change it to %2$s? The days already gone are judged on the new day.', dates ? dates.us(running) : running, dates ? dates.us(qt.day) : qt.day))) {
						return;
					}
					qt.runs = !!running && qt.day <= String(cfg.today || '');
					running = running ? qt.day : '';
					if (qt.day === checkinDay(received, cfg.today || '').ymd) {
						qt = null; // The Received day itself: QT starts on Received, nothing to write.
					}
				}
				// The lines left on "auto" (0.46.38.1): the question names them — the site picks their tank.
				var auto = typeof cfg.autoTankLines === 'function' ? autoTankText(cfg.autoTankLines(), i18n) : '';
				if (!root.confirm(checkinConfirm(received, cfg.today || '', words, dates ? dates.us : null, qt, auto))) {
					return;
				}
				var $btn = $button.prop('disabled', true);
				// The buildings as ticked (0.46.42): one changed and not saved stops the check-in, never dropped without a word.
				var $where = $order.find('.fh-cr-where-box');
				var where = $qtLate.find('.fh-cr-qtlate-tick').is(':checked') && $where.length ? {
					early_where_save: 1,
					early_where: $where.filter(':checked').map(function () { return this.value; }).get(),
					early_where_drawn: $where.filter(function () { return this.defaultChecked; }).map(function () { return this.value; }).get().join(',')
				} : {};
				var gen = $order.find('.fh-cr-where').attr('data-gen') || $('#fh-cr-early').attr('data-gen'); // The QT record this page was drawn with (0.46.42).
				saveOrder(function (reply) {
					$btn.prop('disabled', true); // The save reply re-enabled it; one check-in at a time.
					var post = { action: 'fishotel_cleanroom_order', nonce: cfg.nonce, op: 'checkin', order_id: $order.data('order'), different: different };
					if (running) {
						post.qt_start = running; // The day it runs from, or the one just typed (0.46.42).
					} else if (qt && qt.day) {
						post.qt_start = qt.day; // Start QT late: the QT start goes with the check-in (0.46.36).
					} else if ($qtLate.length) {
						post.qt_late_shown = 1; // Shown and left unticked (or on the Received day): QT starts on Received — the day kept for the order is forgotten (0.46.37).
					}
					$.extend(post, where, checkinGen(reply, gen));
					var refused = function (res) {
						fail(res);
						if (staysOnPage(res)) {
							$orderStatus.removeClass('is-ok').addClass('is-error').text(i18n.earlyNotIn || 'Saved, but nothing was checked in.'); // Never the green "saved" alone.
						}
						$btn.prop('disabled', false);
					};
					var day = saleTyped();
					if (day) {
						post.sale = day; // A Ready to ship day typed and not saved goes with it: the reload would drop it.
					}
					$.post(ajaxUrl(), post)
						.done(function (res) {
							if (!res || !res.success) {
								refused(res);
								return;
							}
							var said = replyAlert(res.data, i18n.saved || 'Saved.');
							if (said) {
								root.alert(said);
							}
							watch.leaving = true; // Checked in: the page shows the groups now.
							root.location.reload();
						})
						.fail(refused);
				}, function () {
					$btn.prop('disabled', false); // The save was refused: nothing was checked in, try again.
				}, 'checkin');
			}

			// "Fish of this order that are already in tanks": tick the groups, see each line's count, tie them.
			var $tie = $order.find('#fh-cr-tie');
			function tieTicks() {
				var ties = {};
				$tie.find('.fh-cr-tie-tick:checked').each(function () {
					var line = String($(this).data('line'));
					(ties[line] = ties[line] || []).push({ head: parseInt($(this).data('head'), 10) || 0, arrived: parseInt($(this).data('arrived'), 10) || 0, warn: String($(this).attr('data-warn') || '') });
				});
				return ties;
			}
			function tieRefresh() {
				var ties = tieTicks();
				var any = false;
				$tie.find('.fh-cr-tie__line').each(function () {
					var $line = $(this);
					var list = ties[String($line.data('line'))] || [];
					var total = 0;
					list.forEach(function (t) { total += t.arrived; });
					any = any || list.length > 0;
					var warned = tieWarned(list);
					$line.find('.fh-cr-tie__count').text(list.length ? tieCount($line.data('received'), $line.data('doa'), total, list.length, i18n.tieCount || {}, warned) : '');
					$line.find('.fh-cr-tie__note').prop('hidden', warned);
				});
				$tie.find('.fh-cr-tie-go').prop('disabled', !any);
			}
			if ($tie.length) {
				tieRefresh();
			}
			$order.on('change', '.fh-cr-tie-tick', tieRefresh);
			$order.on('change', '.fh-cr-tie-other', function () {
				var $select = $(this);
				var head = String($select.val() || '');
				if (!head) {
					return;
				}
				var $line = $select.closest('.fh-cr-tie__line');
				var $have = $line.find('.fh-cr-tie-tick[data-head="' + head + '"]');
				if ($have.length) {
					$have.prop('checked', true);
					notice('fishotel-misc-notice--success', i18n.tieAlready || 'Ticked.');
				} else {
					var $opt = $select.find('option:selected');
					var $li = $('<li/>');
					var $box = $('<input type="checkbox" class="fh-cr-tie-tick" checked>').attr({ 'data-line': $line.data('line'), 'data-head': head, 'data-arrived': $opt.data('arrived') || 0 });
					$li.append($('<label/>').append($box).append(root.document.createTextNode(' ' + $opt.text())));
					// Another fish or size than the line says: said under the row, and again in the question.
					var same = tieSameFish(
						{ fish: String($line.attr('data-fish') || ''), product: String($line.attr('data-product') || ''), size: String($line.attr('data-size') || '') },
						{ fish: String($opt.attr('data-fish') || ''), product: String($opt.attr('data-product') || ''), size: String($opt.attr('data-size') || '') }
					);
					if (!same.fish || !same.size) {
						var warn = fmt(i18n.tieOtherFish || '#%1$d is %2$s; line %3$d says %4$s.', parseInt(head, 10) || 0, String($opt.attr('data-label') || ''), parseInt($line.data('no'), 10) || 0, String($line.attr('data-says') || ''));
						$box.attr('data-warn', warn);
						$li.append($('<ul class="fh-cr-tie__warn"/>').append($('<li/>').text(warn)));
					}
					$line.find('.fh-cr-tie__groups').append($li);
				}
				$select.val('');
				tieRefresh();
			});
			$order.on('click', '.fh-cr-tie-go', function () {
				var ties = tieTicks();
				var count = 0;
				var lines = [];
				// A group ticked on two lines: refused here, before the question (the server refuses it too).
				var doubles = tieDoubles(ties);
				if (doubles.length) {
					// A dialog, not the notice at the top of the page: the owner is at the button, far below it.
					root.alert(doubles.map(function (d) {
						return fmt(i18n.tieDoubled || '#%1$d is ticked on lines %2$s.', d.head, d.lines.map(function (line) {
							return String($tie.find('.fh-cr-tie__line[data-line="' + line + '"]').data('no') || line);
						}).join(', '));
					}).join(' '));
					return;
				}
				Object.keys(ties).forEach(function (line) {
					var $line = $tie.find('.fh-cr-tie__line[data-line="' + line + '"]');
					var total = 0;
					ties[line].forEach(function (t) { total += t.arrived; });
					count += ties[line].length;
					var warns = ties[line].filter(function (t) { return t.warn; }).map(function (t) { return '\n  ' + t.warn; }).join('');
					lines.push(ties[line].map(function (t) { return '#' + t.head; }).join(', ') + ' → ' + ($line.find('.fh-cr-tie__head').text() || '').replace(/\s+/g, ' ').trim() + '\n  ' + tieCount($line.data('received'), $line.data('doa'), total, ties[line].length, i18n.tieCount || {}, tieWarned(ties[line])) + warns);
				});
				if (!count) {
					notice('fishotel-misc-notice--warning', i18n.tieNothing || 'Tick a group first.');
					return;
				}
				var ref = String($tie.data('ref') || '');
				var head = count === 1 ? fmt(i18n.tieConfirm1 || 'Tie 1 group to fish order %s?', ref) : fmt(i18n.tieConfirm || 'Tie %1$d groups to fish order %2$s?', count, ref);
				if (!root.confirm(head + '\n\n' + lines.join('\n'))) {
					return;
				}
				var $btn = $(this).prop('disabled', true);
				saveOrder(function () {
					var data = { action: 'fishotel_cleanroom_order', nonce: cfg.nonce, op: 'tie', order_id: $order.data('order'), ties: {} };
					Object.keys(ties).forEach(function (line) {
						data.ties[line] = ties[line].map(function (t) { return t.head; });
					});
					$.post(ajaxUrl(), data)
						.done(function (res) {
							if (!res || !res.success) {
								fail(res);
								$btn.prop('disabled', false);
								return;
							}
							var said = replyAlert(res.data, i18n.saved || 'Saved.');
							if (said) {
								root.alert(said); // A tie that tied nothing: its refusals (a tie that tied is said on the reloaded page).
							}
							if (reloadAtTop(res.data)) {
								root.scrollTo(0, 0); // The answer is at the top of the reloaded page: it opens there, not where the button was.
							}
							root.location.reload();
						})
						.fail(function (res) {
							fail(res);
							$btn.prop('disabled', false);
						});
				}, function () {
					$btn.prop('disabled', false);
				}, 'tie');
			});
			$order.on('click', '.fh-cr-tie-undo', function () {
				if (!root.confirm(i18n.tieUndo || i18n.confirmUndo || 'Undo?')) {
					return;
				}
				var $btn = $(this).prop('disabled', true);
				$.post(ajaxUrl(), { action: 'fishotel_cleanroom_stay', nonce: cfg.nonce, op: 'undo', stay_id: $btn.data('stay'), event_id: $btn.data('event') })
					.done(function (res) {
						if (!res || !res.success) {
							fail(res);
							$btn.prop('disabled', false);
							return;
						}
						var said = replyAlert(res.data, i18n.saved || 'Saved.');
						if (said) {
							root.alert(said);
						}
						root.location.reload();
					})
					.fail(function (res) {
						fail(res);
						$btn.prop('disabled', false);
					});
			});
			$order.on('click', '.fh-cr-tie-batch', function () {
				// The same act as the Fish groups tab's "Use the fish order's date": the group's own day goes.
				var $btn = $(this).prop('disabled', true);
				$.post(ajaxUrl(), { action: 'fishotel_cleanroom_stay', nonce: cfg.nonce, op: 'ready', stay_id: $btn.data('stay'), date: '' })
					.done(function (res) {
						if (!res || !res.success) {
							fail(res);
							$btn.prop('disabled', false);
							return;
						}
						var said = replyAlert(res.data, '');
						if (said) {
							root.alert(said); // What changed, and the Coming Soon reminder when there is one.
						}
						root.location.reload();
					})
					.fail(function (res) {
						fail(res);
						$btn.prop('disabled', false);
					});
			});

			// "Correct the fish…" on a line: what is typed on the page is saved first, then the line
			// (and its stays) are corrected.
			identifyLine = function (fields, done, failed) {
				saveOrder(function () {
					fields.action = 'fishotel_cleanroom_order';
					fields.nonce = cfg.nonce;
					fields.op = 'identify';
					fields.order_id = $order.data('order');
					$.post(ajaxUrl(), fields).done(done).fail(failed);
				}, function () {
					failed(null); // The save was refused (its notice says why): nothing was corrected.
				}, 'identify');
			};

			$order.on('click', '.fh-cr-order-delete', function () {
				if (!root.confirm(i18n.confirmDelete || 'Delete this fish order and its lines?')) {
					return;
				}
				$.post(ajaxUrl(), { action: 'fishotel_cleanroom_order', nonce: cfg.nonce, op: 'delete', order_id: $order.data('order') })
					.done(function (res) {
						if (!res || !res.success) {
							fail(res);
							return;
						}
						watch.leaving = true; // Deleted, as confirmed: nothing on the page is kept.
						root.location.href = res.data.redirect;
					})
					.fail(fail);
			});

			attachSuggest($lines, '.fh-cr-species', 'suggest', function ($input, item) {
				var $tr = $input.closest('tr');
				var $sci = $tr.find('input[name$="[sci_name]"]');
				var pick = linePick(item, $sci.val());
				$input.val(pick.species);
				$tr.find('input[name$="[species_id]"]').val(pick.species_id);
				$sci.val(pick.sci_name);
				if (item.per_box) {
					$tr.find('input[name$="[per_box]"]').attr('placeholder', item.per_box);
				}
				// What the fish sells for is no longer filled in here: the shop price is read on Save
				// (Shop_Price), and the line's own field holds only a price typed with the pencil.
				refreshBoxes(); // The line has its fish: its remembered share, if any, is offered.
			});
		}

		// The Species tab.
		$(document).on('click', '.fh-cr-species-add-toggle', function () {
			var $card = $('.fh-cr-species-add');
			$card.prop('hidden', !$card.prop('hidden'));
			if (!$card.prop('hidden')) {
				$card.find('[name="name"]').focus();
			}
		});

		$(document).on('click', '.fh-cr-species-toggle', function () {
			var id = $(this).closest('tr').data('species');
			var $fields = $('.fh-cr-species-fields[data-species="' + id + '"]');
			$fields.prop('hidden', !$fields.prop('hidden'));
			if (!$fields.prop('hidden')) {
				($(this).data('focus') === 'product' ? $fields.find('.fh-cr-product-search') : $fields.find('[name="name"]')).focus();
			}
		});

		function speciesPost(fields, $btn) {
			fields.action = 'fishotel_cleanroom_species';
			fields.nonce = cfg.nonce;
			if ($btn) {
				$btn.prop('disabled', true);
			}
			return $.post(ajaxUrl(), fields)
				.fail(fail)
				.always(function () {
					if ($btn) {
						$btn.prop('disabled', false);
					}
				});
		}

		$(document).on('click', '.fh-cr-species-save', function () {
			var $wrap = $(this).closest('.fh-cr-fields__row');
			var fields = { op: 'save' };
			$wrap.find('input[name], select[name]').each(function () { fields[this.name] = this.value; });
			speciesPost(fields, $(this)).done(function (res) {
				if (!res || !res.success) {
					fail(res);
					return;
				}
				notice('fishotel-misc-notice--success', i18n.reloading || 'Saved. Reloading…');
				root.setTimeout(function () { root.location.reload(); }, 600);
			});
		});

		$(document).on('click', '.fh-cr-species-delete', function () {
			var $row = $(this).closest('tr');
			var id = $row.data('species');
			if (!root.confirm(i18n.confirmSpecies || 'Remove this species?')) {
				return;
			}
			speciesPost({ op: 'delete', id: id }, $(this)).done(function (res) {
				if (!res || !res.success) {
					fail(res);
					return;
				}
				$('.fh-cr-species-fields[data-species="' + id + '"]').remove();
				$row.remove();
				notice('fishotel-misc-notice--success', res.data.message || (i18n.saved || 'Saved.'));
			});
		});

		$(document).on('click', '.fh-cr-species-unlink', function () {
			var $wrap = $(this).closest('.fh-cr-fields__row');
			var id = parseInt($wrap.find('input[name="id"]').val(), 10) || 0;
			speciesPost({ op: 'link', id: id, product_id: 0 }, $(this)).done(function (res) {
				if (!res || !res.success) {
					fail(res);
					return;
				}
				notice('fishotel-misc-notice--success', i18n.reloading || 'Saved. Reloading…');
				root.setTimeout(function () { root.location.reload(); }, 600);
			});
		});

		// Stays tab: "Add fish already here" — straight into the tank picked, every unknown stays Unknown.
		function existingArea() {
			return String($('.fh-cr-existing-tank option:selected').data('area') || 'clean');
		}
		function existingHints() {
			var clean = existingArea() === 'clean';
			$('.fh-cr-existing-cleared-clean').prop('hidden', !clean);
			$('.fh-cr-existing-cleared-spa').prop('hidden', clean);
		}
		$(document).on('change', '.fh-cr-existing-tank', existingHints);
		existingHints();

		$(document).on('input', '.fh-cr-existing-search', function () {
			var $box = $(this).closest('.fh-cr-existing');
			var picked = $box.data('picked');
			if (picked && picked.name !== this.value) {
				$box.removeData('picked');
			}
		});
		attachSuggest($(document), '.fh-cr-existing-search', 'suggest', function ($input, item) {
			$input.val(item.name || '');
			$input.closest('.fh-cr-existing').data('picked', { name: item.name || '', product_id: item.product_id || 0 });
		});

		$(document).on('click', '.fh-cr-existing-save', function () {
			var $box = $(this).closest('.fh-cr-existing');
			var $btn = $(this);
			var fields = existingPost({
				tank: $box.find('.fh-cr-existing-tank').val(),
				area: existingArea(),
				text: $box.find('.fh-cr-existing-search').val(),
				picked: $box.data('picked'),
				unknown: $box.find('.fh-cr-existing-unknown').prop('checked'),
				qty: $box.find('.fh-cr-existing-qty').val(),
				size: $box.find('.fh-cr-existing-size').val(),
				arrived: $box.find('.fh-cr-existing-arrived').val(),
				cleared: $box.find('.fh-cr-existing-cleared').val(),
				supplier: $box.find('.fh-cr-existing-supplier').val(),
				origin: $box.find('.fh-cr-existing-origin').val()
			});
			if (!fields.unknown && !fields.species) {
				notice('fishotel-misc-notice--warning', i18n.whichFish || 'Which fish?');
				return;
			}
			fields.nonce = cfg.nonce;
			$btn.prop('disabled', true);
			$.post(ajaxUrl(), fields)
				.done(function (res) {
					if (!res || !res.success) {
						fail(res);
						$btn.prop('disabled', false);
						return;
					}
					notice('fishotel-misc-notice--success', (res.data && res.data.message) || (i18n.saved || 'Saved.'));
					$('.fh-cr-status').first().removeClass('is-error').addClass('is-ok').text(i18n.reloading || 'Saved. Reloading…');
					root.setTimeout(function () { root.location.reload(); }, 1200);
				})
				.fail(function (res) {
					fail(res);
					$btn.prop('disabled', false);
				});
		});

		// Species → "Fish with no product yet": link a fish to a product, or start a draft product for it.
		var np = cfg.noProduct || {};
		var npWords = np.i18n || {};

		function npNonces() {
			return { page: cfg.nonce, draft: np.draftNonce || '', action: np.action };
		}

		function npSay($row, text, isError) {
			$row.find('.fh-cr-np-result').toggleClass('is-error', !!isError).text(text || '');
		}

		function npMessage(res) {
			return (res && res.data && res.data.message) || (res && res.responseJSON && res.responseJSON.data && res.responseJSON.data.message) || (i18n.error || 'Something went wrong.');
		}

		function npLink($row, productId) {
			var fields = noProductPost('link', { key: $row.attr('data-key'), name: $row.attr('data-name') }, productId, npNonces());
			var $buttons = $row.find('button');
			if (!fields || $row.hasClass('is-busy')) {
				return;
			}
			$row.addClass('is-busy');
			$buttons.prop('disabled', true);
			npSay($row, npWords.linking || 'Linking…');
			$.post(ajaxUrl(), fields)
				.done(function (res) {
					if (!res || !res.success) {
						npSay($row, npMessage(res), true);
						$buttons.prop('disabled', false);
						return;
					}
					// Linked: the fish leaves the list. Its row says what was done until the page is reloaded.
					$row.addClass('is-done').find('.fh-cr-np-linkbox').prop('hidden', true);
					npSay($row, res.data.message || (i18n.linked || 'Linked.'));
					$row.find('.fh-cr-np-result').append(' ').append($('<a href="#" class="fh-cr-np-reload"></a>').text(npWords.reload || 'Reload the list'));
				})
				.fail(function (res) {
					npSay($row, npMessage(res), true);
					$buttons.prop('disabled', false);
				})
				.always(function () { $row.removeClass('is-busy'); });
		}

		$(document).on('click', '.fh-cr-np-reload', function (e) {
			e.preventDefault();
			root.location.reload();
		});

		$(document).on('click', '.fh-cr-np-link-open', function () {
			var $box = $(this).closest('.fh-cr-np-row').find('.fh-cr-np-linkbox');
			$box.prop('hidden', !$box.prop('hidden'));
			if (!$box.prop('hidden')) {
				$box.find('.fh-cr-np-search').focus();
			}
		});

		$(document).on('click', '.fh-cr-np-candidate', function () {
			npLink($(this).closest('.fh-cr-np-row'), $(this).attr('data-product'));
		});

		attachSuggest($(document), '.fh-cr-np-search', 'products', function ($input, item) {
			$input.val(item.name || '');
			npLink($input.closest('.fh-cr-np-row'), item.product_id);
		});

		$(document).on('click', '.fh-cr-np-draft', function () {
			var $row = $(this).closest('.fh-cr-np-row');
			var $buttons = $row.find('button');
			var fields = noProductPost('draft', { key: $row.attr('data-key'), name: $row.attr('data-name') }, 0, npNonces());
			if (!fields || $row.hasClass('is-busy')) {
				return; // One request at a time: a second click while the first is under way does nothing.
			}
			$row.addClass('is-busy');
			$buttons.prop('disabled', true);
			npSay($row, npWords.making || 'Making the draft…');
			$.post(ajaxUrl(), fields)
				.done(function (res) {
					if (!res || !res.success) {
						npSay($row, npMessage(res), true);
						$buttons.prop('disabled', false);
						return;
					}
					// The buttons stay off: the fish has its product now. What was done, and the way to the product.
					$row.addClass('is-done').find('.fh-cr-np-linkbox').prop('hidden', true);
					npSay($row, res.data.message || (i18n.saved || 'Saved.'));
					if (res.data.edit_url) {
						$row.find('.fh-cr-np-result').append($('<br>')).append($('<a></a>').attr('href', res.data.edit_url).text(npWords.finish || 'Finish it in the shop →'));
					}
				})
				.fail(function (res) {
					npSay($row, npMessage(res), true);
					$buttons.prop('disabled', false);
				})
				.always(function () { $row.removeClass('is-busy'); });
		});

		/*
		 * Board → a group → "Reserve…": For whom? offers the shop's customers whose name or
		 * e-mail holds what is typed (picking one fills the hidden user_id — the server reads
		 * their name and e-mail from the account); anything typed after that is a name only.
		 */
		var holdTimer = null;
		// Said under the name, always: tied to a customer's account (their own paid order takes the fish) or a name only.
		function holdTie($form) {
			var who = String($form.find('.fh-cr-hold__who').val() || '').trim();
			var user = parseInt($form.find('.fh-cr-hold__user').val(), 10) || 0;
			$form.find('.fh-cr-hold__tie').text(user ? String(i18n.holdAccount || 'Tied to the customer account of %s — their own paid order takes these fish.').replace('%s', who) : (who ? (i18n.holdTyped || 'A name typed, no account: no order takes these by itself — you will be asked when one comes in.') : ''));
		}
		$(document).on('input', '.fh-cr-hold__who', function () {
			var $input = $(this);
			var $form = $input.closest('.fh-cr-hold__form');
			var $list = $form.find('.fh-cr-hold__found');
			$form.find('.fh-cr-hold__user').val('0');
			holdTie($form);
			root.clearTimeout(holdTimer);
			var term = String($input.val() || '').trim();
			if (term.length < 2 || !$form.data('ajax')) {
				$list.prop('hidden', true).empty();
				return;
			}
			holdTimer = root.setTimeout(function () {
				$.post($form.data('ajax'), { action: 'fishotel_cleanroom_suggest', kind: 'customers', term: term, nonce: $form.data('nonce') }).done(function (res) {
					var items = res && res.success && res.data && res.data.items ? res.data.items : [];
					$list.empty().prop('hidden', !items.length);
					items.forEach(function (item) {
						var $b = $('<button type="button" class="button-link"></button>').text(item.label || item.who);
						$b.on('click', function () {
							$input.val(item.who);
							$form.find('.fh-cr-hold__user').val(String(item.user_id || 0));
							holdTie($form);
							$list.prop('hidden', true).empty();
						});
						$list.append($('<li></li>').append($b));
					});
				});
			}, 250);
		});

		attachSuggest($(document), '.fh-cr-product-search', 'products', function ($input, item) {
			var $wrap = $input.closest('.fh-cr-fields__row');
			$wrap.find('input[name="product_id"]').val(item.product_id || '');
			$input.val(item.name || '');
			var id = parseInt($wrap.find('input[name="id"]').val(), 10) || 0;
			if (id > 0 && item.product_id) {
				speciesPost({ op: 'link', id: id, product_id: item.product_id }).done(function (res) {
					if (!res || !res.success) {
						fail(res);
						return;
					}
					notice('fishotel-misc-notice--success', res.data.message || (i18n.linked || 'Linked.'));
					root.setTimeout(function () { root.location.reload(); }, 600);
				});
			}
		});
	});
})(typeof window !== 'undefined' ? window : globalThis, typeof jQuery !== 'undefined' ? jQuery : null);
