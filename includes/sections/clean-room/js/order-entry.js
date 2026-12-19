/**
 * The order page's two views and what belongs to them (Clean Room →
 * Fish orders → an order):
 *
 *   - the Entry / Numbers tabs and the "More columns" switch — both views
 *     are the same rows of the same form (a hidden column is display:none
 *     and still posted), and which one a person left the page in is
 *     remembered for them (the order's "view" op);
 *   - Enter and Tab that walk DOWN a column in Entry: Enter in any number
 *     box, Tab in the receiving columns (Received, then DOA, Box #, % of
 *     box — or Bags), while Tab in Ordered goes on to Cost and from Cost
 *     to the next line's fish — never across into a hidden column, and
 *     never a Save by accident;
 *   - Split in the Tank cell: rows of "how many → which tank" under the
 *     line, "1 per tank", the running "6 of 6 placed" — kept in the
 *     line's hidden `split` field, which Save posts with the rest
 *     (Splits::parts_in() reads it, the check-in carries it out). A line
 *     whose fish was split last time is OFFERED the split opened; it is
 *     written into the field only once the owner has it in front of them
 *     (the Entry view), and "Keep together" takes it away;
 *   - the pencil beside a shop price in Numbers, which types a price of
 *     the owner's own for that line.
 *
 * The pure helpers at the top are exported for node
 * (tests/order-entry.test.js); they mirror Splits (class-splits.php) so
 * the page says what the server will say.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */
(function (root, $) {
	'use strict';

	/* ------------------------------------------------------------------ */
	/*  Pure helpers                                                       */
	/* ------------------------------------------------------------------ */

	var MAX_PARTS = 40;
	var MAX_QTY = 9999;

	/**
	 * A whole number of at most six digits, else 0 (Splits::parts_in()'s
	 * rule: a formula, a negative or a decimal is no count).
	 *
	 * @param {*} value Raw.
	 * @return {number}
	 */
	function whole(value) {
		if (value === null || typeof value === 'undefined' || typeof value === 'boolean' || typeof value === 'object') {
			return 0;
		}
		var text = String(value).replace(/^\s+|\s+$/g, '');
		return /^\d{1,6}$/.test(text) ? parseInt(text, 10) : 0;
	}

	/**
	 * A line's `split` field read back: null when nothing is said, 'none'
	 * when the owner declined an offered split, else the parts — each a
	 * count and a tank id, 0 where one is missing. A row with neither is
	 * dropped. Mirrors Splits::parts_in().
	 *
	 * @param {*} value The field's value (a JSON string) or an array.
	 * @return {Object[]|string|null}
	 */
	function splitParts(value) {
		var raw = value;
		if (typeof raw === 'string') {
			raw = raw.replace(/^\s+|\s+$/g, '');
			if (raw === '') {
				return null;
			}
			if (raw.toLowerCase() === 'none') {
				return 'none';
			}
			try {
				raw = JSON.parse(raw);
			} catch (err) {
				return null;
			}
		}
		if (!Array.isArray(raw)) {
			return null;
		}
		var parts = [];
		raw.forEach(function (row) {
			if (parts.length >= MAX_PARTS || row === null || typeof row !== 'object') {
				return;
			}
			var qty = whole(Array.isArray(row) ? row[0] : row.qty);
			var tank = whole(Array.isArray(row) ? row[1] : row.tank_id);
			if (qty === 0 && tank === 0) {
				return;
			}
			parts.push({ qty: Math.min(MAX_QTY, qty), tank_id: tank });
		});
		return parts.length ? parts : null;
	}

	/**
	 * What a plan is written into the field as: '' for nothing, 'none',
	 * or the JSON of [[count, tank id], …].
	 *
	 * @param {Object[]|string|null} parts splitParts().
	 * @return {string}
	 */
	function splitField(parts) {
		if (parts === 'none') {
			return 'none';
		}
		if (!Array.isArray(parts)) {
			return '';
		}
		var rows = parts.filter(function (part) {
			return whole(part.qty) > 0 || whole(part.tank_id) > 0;
		}).map(function (part) {
			return [whole(part.qty), whole(part.tank_id)];
		});
		return rows.length ? JSON.stringify(rows) : '';
	}

	/**
	 * How many fish a plan places.
	 *
	 * @param {Object[]} parts The parts.
	 * @return {number}
	 */
	function splitPlaced(parts) {
		var sum = 0;
		(Array.isArray(parts) ? parts : []).forEach(function (part) {
			sum += whole(part.qty);
		});
		return sum;
	}

	/**
	 * A line's live fish as typed: received − DOA, never below 0; null
	 * while no received count is typed. Mirrors Splits::live_of().
	 *
	 * @param {*} received The received field.
	 * @param {*} doa      The DOA field.
	 * @return {number|null}
	 */
	function splitLive(received, doa) {
		var text = received === null || typeof received === 'undefined' ? '' : String(received).replace(/^\s+|\s+$/g, '');
		if (!/^\d+$/.test(text)) {
			return null;
		}
		return Math.max(0, parseInt(text, 10) - whole(doa));
	}

	/**
	 * sprintf for "%1$s" / "%s" / "%d" placeholders.
	 *
	 * @param {string} text Template.
	 * @return {string}
	 */
	function fmt(text) {
		var args = Array.prototype.slice.call(arguments, 1);
		var next = 0;
		return String(text || '').replace(/%(?:(\d+)\$)?[sd]/g, function (all, position) {
			var value = position ? args[parseInt(position, 10) - 1] : args[next++];
			return typeof value === 'undefined' ? '' : String(value);
		});
	}

	/**
	 * Tanks by their id.
	 *
	 * @param {Object[]} tanks id, number, label, building_id, area, empty.
	 * @return {Object}
	 */
	function tanksById(tanks) {
		var out = {};
		(tanks || []).forEach(function (tank) {
			out[whole(tank.id)] = tank;
		});
		return out;
	}

	/**
	 * What is wrong with a plan — the sentences Splits::errors() gives: a
	 * part without a tank, a further part without a count (the first tank
	 * needs none), a tank that takes no arrivals, a tank picked twice,
	 * more placed than alive.
	 *
	 * @param {Object[]}    parts The parts.
	 * @param {number|null} live  The live fish; null while nothing is received.
	 * @param {Object}      byId  tanksById().
	 * @param {Object}      t     Templates: noQty, noTank, area, twice, live.
	 * @return {string[]}
	 */
	function splitErrors(parts, live, byId, t) {
		var errors = {};
		var order = [];
		var seen = {};
		function add(key, text) {
			if (!Object.prototype.hasOwnProperty.call(errors, key)) {
				order.push(key);
			}
			errors[key] = text;
		}
		(Array.isArray(parts) ? parts : []).forEach(function (part, index) {
			var qty = whole(part.qty);
			var tank = whole(part.tank_id);
			// The first tank needs no count: what is not placed elsewhere stays there.
			if (qty < 1 && index > 0) {
				add('qty', t.noQty);
			}
			if (tank < 1) {
				add('tank', t.noTank);
				return;
			}
			if (!Object.prototype.hasOwnProperty.call(byId, tank)) {
				add('area', t.area);
				return;
			}
			if (seen[tank]) {
				add('twice' + tank, fmt(t.twice, byId[tank].number));
			}
			seen[tank] = true;
		});
		if (live !== null && typeof live !== 'undefined' && splitPlaced(parts) > live) {
			add('live', fmt(t.live, splitPlaced(parts), Math.max(0, live)));
		}
		return order.map(function (key) { return errors[key]; });
	}

	/**
	 * "1 per tank": one fish to a tank over the next EMPTY Spa tanks — of
	 * the order's building when it has one —, in rack order, skipping the
	 * tanks other lines already use; the line's own first tank leads when
	 * it is one of them. Stops when the empty tanks run out. Mirrors
	 * Splits::one_per_tank().
	 *
	 * @param {number}   live       Live fish.
	 * @param {Object[]} tanks      id, number, building_id, area, empty.
	 * @param {*}        buildingId The order's building ('' / 0 = any).
	 * @param {number[]} taken      Tank ids other lines use.
	 * @param {number}   first      The line's own first tank (0 = none).
	 * @return {Object[]} Parts of one fish each.
	 */
	function onePerTank(live, tanks, buildingId, taken, first) {
		var want = Math.min(Math.max(0, whole(live)), MAX_PARTS);
		var building = whole(buildingId);
		var used = (taken || []).map(whole);
		var free = (tanks || []).filter(function (tank) {
			if (tank.area !== 'spa' || !tank.empty || used.indexOf(whole(tank.id)) >= 0) {
				return false;
			}
			return building < 1 || whole(tank.building_id) === building;
		}).sort(function (a, b) {
			return whole(a.number) - whole(b.number);
		}).map(function (tank) {
			return whole(tank.id);
		});
		var lead = whole(first);
		if (lead > 0 && free.indexOf(lead) >= 0) {
			free = [lead].concat(free.filter(function (id) { return id !== lead; }));
		}
		return free.slice(0, want).map(function (id) {
			return { qty: 1, tank_id: id };
		});
	}

	/**
	 * The running count under a split: "6 of 6 placed", and whether that
	 * is all of them ('full'), too many ('over') or neither. A fish is
	 * placed once its row has a tank: a count typed beside "— tank —" is
	 * not in a tank yet.
	 *
	 * @param {Object[]}    parts The parts.
	 * @param {number|null} live  The live fish; null while nothing is received.
	 * @param {Object}      t     Templates: placed, placedOnly.
	 * @return {{text: string, state: string, placed: number}}
	 */
	function splitCount(parts, live, t) {
		var placed = splitPlaced((Array.isArray(parts) ? parts : []).filter(function (part) { return whole(part.tank_id) > 0; }));
		if (live === null || typeof live === 'undefined') {
			return { text: fmt(t.placedOnly, placed), state: '', placed: placed };
		}
		return {
			text: fmt(t.placed, placed, live),
			state: placed > live ? 'over' : (placed === live && live > 0 ? 'full' : ''),
			placed: placed
		};
	}

	/**
	 * Where Enter or Tab goes from a field of the grid.
	 *
	 * In a receiving column (`down`, in walking order) both keys go to the
	 * next line's field of that column — the one above with Shift. At the
	 * end of the column Tab goes on to the top of the next receiving
	 * column (the bottom of the one before, with Shift) and Enter stays.
	 * In any other number box Enter goes down its column too, while Tab
	 * keeps to the ordering fields: from Ordered to Cost, from Cost to the
	 * next line's fish (and back with Shift).
	 *
	 * @param {string}   field  The field's name (qty_received, unit_price, …).
	 * @param {number}   index  Its place among the fields of its column.
	 * @param {Object}   counts How many fields each column has.
	 * @param {boolean}  back   Shift held.
	 * @param {string}   key    'Enter' or 'Tab'.
	 * @param {string[]} down   The receiving columns, in walking order.
	 * @return {Object|null|undefined} {field, index} to focus that one, {field, same: true}
	 *         for a field of the same line, {field, row: 1} for one of the next line; null to
	 *         stay put (the key does nothing); undefined to leave the key to the browser.
	 */
	function nextField(field, index, counts, back, key, down) {
		var n = (counts && counts[field]) || 0;
		var col = (down || []).indexOf(field);
		var next = index + (back ? -1 : 1);

		if (col >= 0 || key === 'Enter') {
			if (next >= 0 && next < n) {
				return { field: field, index: next };
			}
			if (key === 'Enter' || col < 0) {
				return null;
			}
			var other = col + (back ? -1 : 1);
			while (other >= 0 && other < down.length && !((counts && counts[down[other]]) > 0)) {
				other += back ? -1 : 1;
			}
			if (other < 0 || other >= down.length) {
				return undefined;
			}
			return { field: down[other], index: back ? counts[down[other]] - 1 : 0 };
		}

		if (field === 'qty_ordered' && !back) {
			return { field: 'unit_price', same: true };
		}
		if (field === 'unit_price') {
			return back ? { field: 'qty_ordered', same: true } : { field: 'species', row: 1 };
		}
		return undefined;
	}

	/**
	 * Whether an offered "1 per tank" may be laid out by itself — as a
	 * proposal, never as a plan: only for a fish that went one per tank
	 * last time, with a received count typed, and for no more fish than
	 * that was. Three butterflies last time do not lay out 93 this time.
	 *
	 * @param {string} kind The line's offer: 'ones' | 'some' | ''.
	 * @param {number} last Over how many tanks it went last time (0 = not known).
	 * @param {?number} live The line's live fish (null = no count typed).
	 * @return {boolean}
	 */
	function offerLaysOut(kind, last, live) {
		return kind === 'ones' && live !== null && whole(live) > 1 && whole(last) > 0 && whole(live) <= whole(last);
	}

	/**
	 * Why an offer that lays nothing out lays nothing out — which of the
	 * sentences under the empty rows is the true one: no count typed yet,
	 * more fish than went one per tank last time, a single fish, or the
	 * count is there and the empty tanks are not.
	 *
	 * @param {string} kind The line's offer: 'ones' | 'some' | ''.
	 * @param {number} last Over how many tanks it went last time.
	 * @param {?number} live The line's live fish (null = no count typed).
	 * @return {string} 'some' | 'later' | 'more' | 'one' | 'tanks'
	 */
	function offerWhy(kind, last, live) {
		if (kind !== 'ones') {
			return 'some';
		}
		if (live === null) {
			return 'later';
		}
		if (whole(last) > 0 && whole(live) > whole(last)) {
			return 'more';
		}
		return whole(live) < 2 ? 'one' : 'tanks';
	}

	/**
	 * Where the lines are SHOWN (pure, 0.46.38.1: "If we didnt get any of
	 * the fish on the order those fish should simply fall down to the
	 * bottom of the list"): once any line has a Received number above 0,
	 * the lines whose Received is 0 go to the bottom, in their own order,
	 * under "Did not come". A line whose Received is empty is not typed yet
	 * and stays. Display only: the line numbers and the order a Save posts
	 * never change (postOrder()).
	 *
	 * @param {Object[]} rows {key, at: the line's place in the order, received: as typed}.
	 * @return {{came: string[], gone: string[]}} Keys, in the order to show them.
	 */
	function shownOrder(rows) {
		var list = (rows || []).slice().sort(function (a, b) { return (a.at - b.at) || 0; });
		var count = function (value) {
			var text = String(value === null || typeof value === 'undefined' ? '' : value).replace(/^\s+|\s+$/g, '');
			return /^\d+$/.test(text) ? parseInt(text, 10) : null;
		};
		var any = list.some(function (row) { return (count(row.received) || 0) > 0; });
		var out = { came: [], gone: [] };
		list.forEach(function (row) {
			(any && count(row.received) === 0 ? out.gone : out.came).push(String(row.key));
		});
		return out;
	}

	/**
	 * Which of a line's boxes are still needed before check-in (pure,
	 * 0.46.38.1): on a line with live fish (Received − DOA above 0), the
	 * Tank while it says "auto" — unless the line is split — and the Size
	 * while it says "—". A line already checked in, with nothing received
	 * or with every fish dead, needs nothing.
	 *
	 * @param {Object} row received, doa, tank ('' = auto), split (bool), size ('' = —), linked (bool).
	 * @return {{tank: boolean, size: boolean}}
	 */
	function neededOf(row) {
		var r = row || {};
		var live = splitLive(r.received, r.doa);
		if (r.linked || live === null || live < 1) {
			return { tank: false, size: false };
		}
		return {
			tank: String(r.tank || '') === '' && !r.split,
			size: String(r.size || '') === ''
		};
	}

	/**
	 * The words beside "Check in received fish" (pure): '' when no line
	 * needs anything.
	 *
	 * @param {number} n Lines that still need a tank or a size.
	 * @param {Object} w neededOne, neededMany.
	 * @return {string}
	 */
	function neededText(n, w) {
		var words = w || {};
		n = whole(n);
		if (n < 1) {
			return '';
		}
		return n === 1 ? fmt(words.neededOne || '1 line still needs a tank or a size', n) : fmt(words.neededMany || '%d lines still need a tank or a size', n);
	}

	/**
	 * The amber count at the top of the order (pure, 0.46.38.1): "2 sci
	 * names to look up" — the lines whose Sci name is empty with a "sent
	 * as" note showing. '' when there are none.
	 *
	 * @param {number} n The lines.
	 * @param {Object} w sciLookOne, sciLookMany.
	 * @return {string}
	 */
	function sciLookText(n, w) {
		var words = w || {};
		n = whole(n);
		if (n < 1) {
			return '';
		}
		return n === 1 ? fmt(words.sciLookOne || '%d sci name to look up', n) : fmt(words.sciLookMany || '%d sci names to look up', n);
	}

	/**
	 * The line to keep in place when the page tidies itself after a Save
	 * (pure): the line of the field the owner was in, when it is in view;
	 * else the first line whose bottom is below the frozen headings. A line
	 * that this Save moves (to or from "Did not come") is never the anchor:
	 * what he looks at stays where it is, the moved line goes to its place.
	 *
	 * @param {Object[]} rows   {top, bottom, moved} of every line, as shown.
	 * @param {number}   focus  The index of the line the owner was in (-1 = none).
	 * @param {number}   below  The bottom of the frozen headings (or the admin bar).
	 * @param {number}   height The window's height.
	 * @return {number} An index, -1 when there is no line.
	 */
	function placeAnchor(rows, focus, below, height) {
		var list = rows || [];
		var still = function (i) { return list[i] && !list[i].moved; };
		if (focus >= 0 && still(focus) && list[focus].bottom > below && list[focus].top < height) {
			return focus;
		}
		for (var i = 0; i < list.length; i++) {
			if (still(i) && list[i].bottom > below) {
				return i;
			}
		}
		for (var j = list.length - 1; j >= 0; j--) {
			if (still(j)) {
				return j;
			}
		}
		return -1;
	}

	/**
	 * The split editors a successful Save folds back to their summary
	 * (pure): every open one but an offer that was never used — that is
	 * only a proposal, drawn again as it was when the page loads.
	 *
	 * @param {Object[]} panels {offer: bool}.
	 * @return {number[]} Their indexes.
	 */
	function foldAfterSave(panels) {
		var out = [];
		(panels || []).forEach(function (panel, i) {
			if (!(panel && panel.offer)) {
				out.push(i);
			}
		});
		return out;
	}

	var api = {
		offerLaysOut: offerLaysOut,
		offerWhy: offerWhy,
		whole: whole,
		splitParts: splitParts,
		splitField: splitField,
		splitPlaced: splitPlaced,
		splitLive: splitLive,
		splitErrors: splitErrors,
		splitCount: splitCount,
		onePerTank: onePerTank,
		tanksById: tanksById,
		nextField: nextField,
		shownOrder: shownOrder,
		neededOf: neededOf,
		neededText: neededText,
		sciLookText: sciLookText,
		placeAnchor: placeAnchor,
		foldAfterSave: foldAfterSave,
		fmt: fmt
	};
	if (typeof module !== 'undefined' && module.exports) {
		module.exports = api;
	}
	if (!$) {
		return;
	}

	/* ------------------------------------------------------------------ */
	/*  The page                                                           */
	/* ------------------------------------------------------------------ */

	$(function () {
		var $order = $('#fh-cr-order');
		var $table = $('#fh-cr-lines');
		if (!$order.length || !$table.length) {
			return;
		}
		var $grid = $table.find('tbody');
		var admin = root.fhCleanRoomAdmin || {};
		var cfg = root.fhCleanRoomEntry || {};
		var t = cfg.i18n || {};
		var cols = parseInt($table.attr('data-cols'), 10) || 26;
		var tanks = [];
		try {
			tanks = JSON.parse($table.attr('data-split-tanks') || '[]') || [];
		} catch (err) {
			tanks = [];
		}
		var byId = tanksById(tanks);

		/*
		 * A row that opens under a line (the split rows, the Identify panel)
		 * spans the columns that are SHOWN — in a table of fixed widths a
		 * colspan wider than that would add empty columns and squeeze the
		 * fish. Kept right whenever such a row appears or the columns change.
		 */
		function shownColumns() {
			return $table.find('thead th').filter(function () { return this.offsetParent !== null; }).length || cols;
		}

		function fitRows() {
			var n = shownColumns();
			$grid.children('tr.fh-cr-split-row, tr.fh-cr-identify, tr.fh-cr-gone-head').children('td').each(function () {
				if (parseInt(this.getAttribute('colspan'), 10) !== n) {
					this.setAttribute('colspan', n);
				}
			});
		}

		if (root.MutationObserver) {
			new root.MutationObserver(fitRows).observe($grid[0], { childList: true });
		}
		$order.on('change', '[name="cost_mode"]', function () {
			root.setTimeout(fitRows, 0); // After the page has switched the mode's columns.
		});

		/* ---- The two views ---- */

		function remember(what) {
			if (!admin.ajaxUrl) {
				return;
			}
			$.post(admin.ajaxUrl, $.extend({ action: 'fishotel_cleanroom_order', nonce: admin.nonce, op: 'view', stage: $order.attr('data-stage') || 'working' }, what));
		}

		var offered = false;

		function setView(view) {
			$order.attr('data-view', view);
			$order.find('.fh-cr-view-tab').each(function () {
				var on = $(this).attr('data-view') === view;
				$(this).toggleClass('is-on', on).attr('aria-selected', on ? 'true' : 'false');
			});
			if (view === 'entry' && !offered) {
				offerSplits();
			}
			fitRows();
		}

		$order.on('click', '.fh-cr-view-tab', function () {
			var view = $(this).attr('data-view') === 'numbers' ? 'numbers' : 'entry';
			if ($order.attr('data-view') === view) {
				return;
			}
			setView(view);
			remember({ view: view });
		});

		$order.on('change', '.fh-cr-more-toggle', function () {
			$order.attr('data-more', this.checked ? '1' : '0');
			fitRows();
			remember({ more: this.checked ? 1 : 0 });
		});

		/* ---- The pencil: a price of the owner's own ---- */

		$order.on('click', '.fh-cr-worth-edit', function () {
			var $input = $(this).closest('td').find('.fh-cr-worth-input');
			var open = $input.prop('hidden');
			$input.prop('hidden', !open);
			$(this).attr('aria-expanded', open ? 'true' : 'false');
			if (open) {
				$input.trigger('focus').trigger('select');
			}
		});

		$order.on('input change', '.fh-cr-worth-input', function () {
			var $cell = $(this).closest('td');
			var typed = $.trim(String($(this).val())) !== '';
			$cell.toggleClass('is-typed', typed);
			$cell.find('.fh-cr-shop__price').attr('title', typed ? (t.worthTyped || '') : (t.worthCleared || ''));
		});

		/* ---- Enter and Tab walk down a column ---- */

		var WALK = ['qty_received', 'qty_doa', 'box_no', 'box_pct', 'bags'];

		function fieldOf(el) {
			var m = /\[([a-z_]+)\]$/.exec(String(el.name || ''));
			return m ? m[1] : '';
		}

		function column(field) {
			return $grid.find('tr.fh-cr-line [name$="[' + field + ']"]').filter(function () {
				return this.offsetParent !== null; // Shown: not in a hidden view, mode or row.
			});
		}

		// The number boxes, and the Cost box (a text box since 0.46.35: it reads "$12.34").
		$order.on('keydown', 'tr.fh-cr-line input[type="number"], tr.fh-cr-line input.fh-cr-input--cost', function (e) {
			if ((e.key !== 'Enter' && e.key !== 'Tab') || e.altKey || e.ctrlKey || e.metaKey || $order.attr('data-view') !== 'entry') {
				return;
			}
			var field = fieldOf(this);
			if (!field) {
				return;
			}
			var down = WALK.filter(function (name) { return column(name).length > 0; });
			var counts = {};
			down.concat([field]).forEach(function (name) { counts[name] = column(name).length; });
			var target = nextField(field, column(field).index(this), counts, e.shiftKey, e.key, down);
			if (typeof target === 'undefined') {
				return;
			}
			e.preventDefault(); // Also keeps Enter from saving by accident.
			if (target === null) {
				return;
			}
			var $to;
			if (target.same) {
				$to = $(this).closest('tr').find('[name$="[' + target.field + ']"]');
			} else if (target.row) {
				$to = $(this).closest('tr').nextAll('tr.fh-cr-line').first().find('[name$="[' + target.field + ']"]');
				if (!$to.length) {
					$to = $order.find('.fh-cr-line-add'); // The last line: on to "Add line".
				}
			} else {
				$to = column(target.field).eq(target.index);
			}
			if ($to.length) {
				$to.trigger('focus');
				if ($to.is('input')) {
					$to.trigger('select');
				}
			}
		});

		// On a narrow window the scientific name reads under the fish (its field is behind "More
		// columns" there): it follows whatever fills the field — typing, or a fish picked from the list.
		$order.on('input change', 'tr.fh-cr-line', function () {
			var $row = $(this);
			$row.find('.fh-cr-line__sci').text($.trim(String($row.find('input[name$="[sci_name]"]').val() || '')));
		});

		/* ---- "sent as" under an empty Sci name (0.46.38.1) ---- */

		// The note shows while the Sci name box is empty; "Use it" puts the name back in the box, "none"
		// hides the note (Save keeps either). Nothing is saved until Save.
		function sentShow($row) {
			var $note = $row.find('.fh-cr-sent');
			if (!$note.length) {
				return;
			}
			var empty = $.trim(String($row.find('input[name$="[sci_name]"]').val() || '')) === '';
			$note.prop('hidden', !empty || $note.find('.fh-cr-sent-field').val() === '1');
		}
		$order.on('input change', 'tr.fh-cr-line input[name$="[sci_name]"]', function () {
			sentShow($(this).closest('tr.fh-cr-line'));
		});
		$order.on('click', '.fh-cr-sent-use', function () {
			var $row = $(this).closest('tr.fh-cr-line');
			$row.find('input[name$="[sci_name]"]').val(String($(this).closest('.fh-cr-sent').attr('data-sent') || '')).trigger('input').trigger('focus');
		});
		$order.on('click', '.fh-cr-sent-off', function () {
			var $row = $(this).closest('tr.fh-cr-line');
			$row.find('.fh-cr-sent-field').val('1');
			sentShow($row);
			$row.find('input[name$="[sci_name]"]').trigger('focus');
		});

		/* ---- Split ---- */

		function fieldEl($row) {
			return $row.find('.fh-cr-split-field');
		}

		function partsOf($row) {
			var parts = splitParts(fieldEl($row).val());
			return Array.isArray(parts) ? parts : [];
		}

		function liveOf($row) {
			return splitLive($row.find('input[name$="[qty_received]"]').val(), $row.find('input[name$="[qty_doa]"]').val());
		}

		function panelOf($row) {
			var $next = $row.next('tr.fh-cr-split-row');
			return $next.length ? $next : null;
		}

		/* The tanks the other lines of the page already use: their plans, else their Tank cell. */
		function takenElsewhere($row) {
			var out = [];
			$grid.find('tr.fh-cr-line').not($row).each(function () {
				var $other = $(this);
				var parts = partsOf($other);
				if (parts.length) {
					parts.forEach(function (part) { out.push(whole(part.tank_id)); });
					return;
				}
				var tank = whole($other.find('select[name$="[tank_id]"]').val());
				if (tank > 0) {
					out.push(tank);
				}
			});
			return out;
		}

		/* The line as its plan stands: the hidden field, the Tank cell, the Split button. */
		function commit($row, parts) {
			var value = splitField(parts);
			var $open = panelOf($row);
			if ($open && $open.data('offer')) {
				// Pressed, typed or picked: the owner has had it in front of them — it is their plan now.
				$open.removeData('offer').removeClass('is-offer').find('.fh-cr-split__use').remove();
			}
			fieldEl($row).val(value);
			var list = Array.isArray(parts) ? parts.filter(function (part) { return whole(part.tank_id) > 0; }) : [];
			var split = list.length > 1 || (list.length === 1 && value !== '' && !$row.find('select[name$="[tank_id]"] option[value="' + list[0].tank_id + '"]').length);
			var $said = $row.find('.fh-cr-split-said');
			$row.toggleClass('is-split', split);
			if (list.length) {
				// A split line arrives in the first tank of its plan: the Tank cell follows where it can.
				var $tank = $row.find('select[name$="[tank_id]"]');
				if ($tank.find('option[value="' + list[0].tank_id + '"]').length) {
					$tank.val(String(list[0].tank_id));
				}
			}
			var words = list.map(function (part) {
				return fmt(t.part || '%1$s → %2$s', whole(part.qty), byId[part.tank_id] ? byId[part.tank_id].name : '?');
			}).join(' · ');
			$said.text(split ? (list.length > 1 ? fmt(t.saidTanks || '%d tanks', list.length) : (byId[list[0].tank_id] ? byId[list[0].tank_id].label : '')) : '').attr('title', words);
			$row.find('.fh-cr-split-open').text(split ? (t.edit || 'Edit') : (t.split || 'Split'));
			if (typeof refreshNeeded === 'function') {
				refreshNeeded(); // A split line counts as having a tank (0.46.38.1).
			}
		}

		function tankSelect(parts, i) {
			var $select = $('<select class="fh-cr-input fh-cr-split__tank"></select>');
			$select.append($('<option value=""></option>').text(t.pickTank || '— tank —'));
			var mine = whole(parts[i].tank_id);
			var others = parts.filter(function (part, j) { return j !== i; }).map(function (part) { return whole(part.tank_id); });
			tanks.forEach(function (tank) {
				var id = whole(tank.id);
				var $option = $('<option></option>').val(String(id)).text(tank.label + (tank.empty ? '' : ' · ' + (t.hasFish || 'has fish')));
				if (others.indexOf(id) >= 0) {
					$option.prop('disabled', true); // A tank cannot be picked twice for one line.
				}
				$select.append($option);
			});
			if (mine > 0 && !byId[mine]) {
				$select.append($('<option></option>').val(String(mine)).text(t.goneTank || '(no longer a tank for arrivals)'));
			}
			$select.val(mine > 0 ? String(mine) : '');
			return $select;
		}

		function drawCount($row, $panel, parts) {
			var live = liveOf($row);
			var count = splitCount(parts, live, { placed: t.placed || '%1$d of %2$d placed', placedOnly: t.placedOnly || '%1$d placed' });
			var errors = splitErrors(parts.filter(function (part) { return whole(part.qty) > 0 || whole(part.tank_id) > 0; }), live, byId, {
				noQty: t.noQty || '', noTank: t.noTank || '', area: t.area || '', twice: t.twice || '%s', live: t.live || ''
			});
			var rest = live !== null && count.placed > 0 && count.placed < live ? ' — ' + fmt(t.rest || '%d stay in the first tank', live - count.placed) : '';
			$panel.find('.fh-cr-split__count').text(count.text + rest).removeClass('is-full is-over').addClass(count.state ? 'is-' + count.state : '');
			$panel.find('.fh-cr-split__errors').text(errors.join(' · '));
		}

		function draw($row, parts, why) {
			var $panel = panelOf($row);
			if (!$panel) {
				$panel = $('<tr class="fh-cr-split-row"><td></td></tr>');
				$panel.find('td').attr('colspan', shownColumns());
				$row.after($panel);
			}
			if (typeof why === 'string') {
				$panel.data('why', why);
			}
			var $td = $panel.find('td').empty();
			$panel.toggleClass('is-offer', !!$panel.data('offer'));
			var $box = $('<div class="fh-cr-split"></div>').appendTo($td);
			$('<span class="fh-cr-split__title"></span>').text(fmt(t.title || 'Split %s over tanks:', $.trim($row.find('.fh-cr-species').val()) || (t.thisLine || 'this line'))).appendTo($box);
			var $parts = $('<span class="fh-cr-split__parts"></span>').appendTo($box);
			parts.forEach(function (part, i) {
				var $part = $('<span class="fh-cr-split__part"></span>').attr('data-part', i);
				$('<input type="number" class="fh-cr-input fh-cr-split__qty" min="1" max="9999" step="1">').val(whole(part.qty) > 0 ? String(whole(part.qty)) : '').attr('aria-label', t.howMany || 'How many').attr('placeholder', i === 0 ? (t.theRest || 'rest') : '').appendTo($part);
				$part.append(document.createTextNode(' → '));
				tankSelect(parts, i).attr('aria-label', t.whichTank || 'Which tank').appendTo($part);
				if (i === 0) {
					$('<span class="fh-cr-sub fh-cr-sub--inline"></span>').text(t.firstTank || 'first tank').appendTo($part);
				}
				$('<button type="button" class="button-link fh-cr-split__remove">&times;</button>').attr('title', t.removePart || 'Remove').appendTo($part);
				$parts.append($part);
			});
			$('<button type="button" class="button button-small fh-cr-split__add"></button>').text(t.addTank || '+ tank').appendTo($box);
			$('<button type="button" class="button button-small fh-cr-split__ones"></button>').text(t.ones || '1 per tank').attr('title', t.onesTitle || '').appendTo($box);
			if ($panel.data('offer') && parts.length > 1) {
				// An offer is a proposal: the line's field stays empty until this is pressed (or a row is changed).
				$('<button type="button" class="button button-small button-primary fh-cr-split__use"></button>').text(t.use || 'Use this split').attr('title', t.useTitle || '').appendTo($box);
			}
			$('<button type="button" class="button button-small fh-cr-split__none"></button>').text(t.keep || 'Keep together').attr('title', t.keepTitle || '').appendTo($box);
			$('<span class="fh-cr-split__count" aria-live="polite"></span>').appendTo($box);
			$('<span class="fh-cr-split__errors fh-cr-warn" aria-live="polite"></span>').appendTo($box);
			if ($panel.data('why')) {
				$('<span class="fh-cr-split__why"></span>').text($panel.data('why')).appendTo($box);
			}
			$row.find('.fh-cr-split-open').attr('aria-expanded', 'true');
			drawCount($row, $panel, parts);
			return $panel;
		}

		/* The parts as the panel's rows stand (a row may still lack its count or its tank). */
		function read($panel) {
			return $panel.find('.fh-cr-split__part').map(function () {
				return { qty: whole($(this).find('.fh-cr-split__qty').val()), tank_id: whole($(this).find('.fh-cr-split__tank').val()) };
			}).get();
		}

		function close($row) {
			var $panel = panelOf($row);
			if ($panel) {
				$panel.remove();
			}
			$row.find('.fh-cr-split-open').attr('aria-expanded', 'false');
		}

		function layOnes($row) {
			var live = liveOf($row);
			if (live === null) {
				return null;
			}
			var first = whole($row.find('select[name$="[tank_id]"]').val());
			return onePerTank(live, tanks, $order.find('[name="building_id"]').val(), takenElsewhere($row), first);
		}

		function onesNote(parts, live) {
			if (live === null) {
				return t.onesNoCount || 'Type the received count first.';
			}
			if (!parts.length && live > 0) {
				return t.onesNone || 'No empty Spa tank is left for this line.';
			}
			if (parts.length < Math.min(live, MAX_PARTS)) {
				return fmt(t.onesShort || 'Only %1$d empty Spa tanks: the other %2$d stay in the first tank.', parts.length, live - parts.length);
			}
			return '';
		}

		$order.on('click', '.fh-cr-split-open', function () {
			var $row = $(this).closest('tr.fh-cr-line');
			if (panelOf($row)) {
				close($row); // The plan stays in the line's field; the Tank cell says what it is.
				return;
			}
			$row.removeData('auto');
			var parts = partsOf($row);
			if (!parts.length) {
				// Two empty rows to start from: the first tank (the Tank cell's, when one is picked) and one more.
				parts = [{ qty: 0, tank_id: whole($row.find('select[name$="[tank_id]"]').val()) }, { qty: 0, tank_id: 0 }];
			}
			draw($row, parts, '');
		});

		$order.on('click', '.fh-cr-split__add', function () {
			var $panel = $(this).closest('tr.fh-cr-split-row');
			var $row = $panel.prev('tr.fh-cr-line');
			var parts = read($panel);
			if (parts.length >= MAX_PARTS) {
				return;
			}
			$row.removeData('auto');
			parts.push({ qty: 0, tank_id: 0 });
			draw($row, parts);
			commit($row, parts);
			panelOf($row).find('.fh-cr-split__part').last().find('.fh-cr-split__qty').trigger('focus');
		});

		$order.on('click', '.fh-cr-split__remove', function () {
			var $panel = $(this).closest('tr.fh-cr-split-row');
			var $row = $panel.prev('tr.fh-cr-line');
			var parts = read($panel);
			parts.splice(parseInt($(this).closest('.fh-cr-split__part').attr('data-part'), 10), 1);
			$row.removeData('auto');
			draw($row, parts);
			commit($row, parts);
		});

		$order.on('click', '.fh-cr-split__ones', function () {
			var $panel = $(this).closest('tr.fh-cr-split-row');
			var $row = $panel.prev('tr.fh-cr-line');
			var parts = layOnes($row);
			$row.removeData('auto');
			if (parts === null) {
				$panel.find('.fh-cr-split__errors').text(onesNote([], null));
				return;
			}
			draw($row, parts);
			commit($row, parts);
			var note = onesNote(parts, liveOf($row));
			if (note) {
				panelOf($row).find('.fh-cr-split__errors').text(note);
			}
		});

		$order.on('click', '.fh-cr-split__use', function () {
			var $panel = $(this).closest('tr.fh-cr-split-row');
			var $row = $panel.prev('tr.fh-cr-line');
			var parts = read($panel);
			$row.removeData('auto');
			commit($row, parts);
			draw($row, parts);
		});

		$order.on('click', '.fh-cr-split__none', function () {
			var $row = $(this).closest('tr.fh-cr-split-row').prev('tr.fh-cr-line');
			// An offered split that is declined is not offered again on this line.
			commit($row, $row.attr('data-split-offer') ? 'none' : null);
			$row.removeData('auto');
			close($row);
		});

		$order.on('input change', '.fh-cr-split__qty, .fh-cr-split__tank', function (e) {
			var $panel = $(this).closest('tr.fh-cr-split-row');
			var $row = $panel.prev('tr.fh-cr-line');
			var parts = read($panel);
			$row.removeData('auto');
			commit($row, parts);
			if (e.type === 'change' && $(this).is('select')) {
				draw($row, parts); // The tank is taken: the other rows no longer offer it.
			} else {
				drawCount($row, $panel, parts);
			}
		});

		// Enter in a split row goes on to the next part; it never saves the order.
		$order.on('keydown', '.fh-cr-split__qty', function (e) {
			if (e.key !== 'Enter') {
				return;
			}
			e.preventDefault();
			$(this).closest('.fh-cr-split__part').next('.fh-cr-split__part').find('.fh-cr-split__qty').trigger('focus').trigger('select');
		});

		// The counts move: the running "placed" follows, and a proposal that is still only a proposal is drawn again.
		$order.on('input change', 'tr.fh-cr-line input[name$="[qty_received]"], tr.fh-cr-line input[name$="[qty_doa]"]', function () {
			var $row = $(this).closest('tr.fh-cr-line');
			var $panel = panelOf($row);
			if (!$panel) {
				return;
			}
			if ($row.data('auto') && $panel.data('offer')) {
				propose($row); // Still only a proposal: it follows the count, and nothing is planned.
				return;
			}
			drawCount($row, $panel, read($panel));
		});

		// The Tank cell picked by hand: a line that is not split follows it (a plan of one part is only
		// its tank); an open panel takes it as its first tank.
		$order.on('change', 'tr.fh-cr-line select[name$="[tank_id]"]', function () {
			var $row = $(this).closest('tr.fh-cr-line');
			var $panel = panelOf($row);
			if ($panel) {
				var parts = read($panel);
				if (parts.length) {
					parts[0].tank_id = whole(this.value);
					draw($row, parts);
					if (fieldEl($row).val() !== '' && fieldEl($row).val() !== 'none') {
						commit($row, parts);
					}
				}
				return;
			}
			if (partsOf($row).length <= 1 && fieldEl($row).val() !== 'none') {
				fieldEl($row).val('');
			}
		});

		/*
		 * A fish that was split last time: its line offers the split, opened
		 * — a proposal (propose()), and only in the Entry view. Nothing is
		 * written into the line's field by drawing it.
		 */
		function offerSplits() {
			offered = true;
			$grid.find('tr.fh-cr-line[data-split-offer]').each(function () {
				var $row = $(this);
				if (fieldEl($row).val() !== '' || panelOf($row) || !fieldEl($row).length) {
					return;
				}
				$row.data('auto', $row.attr('data-split-offer') === 'ones');
				propose($row);
			});
		}

		/*
		 * Draw a line's offer. It is a PROPOSAL: the rows are laid out for
		 * the owner to look at, the line's field stays empty, and Save and
		 * Check in keep the line together until "Use this split" is pressed
		 * or a row is changed. "1 per tank" is laid out by itself only for
		 * as many fish as went one per tank last time (offerLaysOut()).
		 */
		function propose($row) {
			var kind = String($row.attr('data-split-offer') || '');
			var last = whole($row.attr('data-split-last'));
			var live = liveOf($row);
			var parts = offerLaysOut(kind, last, live) ? layOnes($row) : null;
			var why = {
				some: t.offerSome || '',
				later: t.offerOnesLater || '',
				more: fmt(t.offerOnesMore || '', last, live),
				one: t.offerOnesOne || t.offerSome || '',
				tanks: t.offerOnesTanks || t.onesNone || ''
			}[offerWhy(kind, last, live)];
			var $panel = panelOf($row);
			if (!$panel) {
				$panel = draw($row, [], '');
			}
			$panel.data('offer', true);
			if (parts === null || parts.length < 2) {
				draw($row, [], why);
				return;
			}
			draw($row, parts, t.offerOnes || '');
			var note = onesNote(parts, live);
			if (note) {
				panelOf($row).find('.fh-cr-split__errors').text(note);
			}
		}

		/* ---- 0.46.38.1: did not come, needed boxes, a tidy Save that keeps the owner's place ---- */

		var orderId = String($order.attr('data-order') || '');
		var lastField = null; // The grid field the owner was in last.
		$grid.on('focusin', 'tr.fh-cr-line input, tr.fh-cr-line select', function () {
			lastField = this;
		});

		/* The number in a line row's field names (lines[N][…]): its place in the order. */
		function keyOf($row) {
			var m = /^lines\[([^\]]+)\]/.exec(String($row.find('[name^="lines["]').first().attr('name') || ''));
			return m ? m[1] : '';
		}

		/* A line row with the rows that open under it (its split editor, the Correct the fish… panel). */
		function withFollowers($row) {
			return $row.add($row.nextUntil('tr.fh-cr-line, tr.fh-cr-gone-head'));
		}

		/*
		 * The lines that did not come go to the bottom under "Did not come · N" (shownOrder()) — only
		 * when the page loads and after a successful Save, never while the owner types. Display only:
		 * the field names (the line numbers) stay as they are.
		 */
		function plan() {
			var $rows = $grid.children('tr.fh-cr-line');
			var byKey = {};
			var rows = $rows.map(function (i) {
				var $row = $(this);
				var key = keyOf($row);
				var at = /^\d+$/.test(key) ? parseInt(key, 10) : 100000 + i; // A line just added: after the others.
				byKey[key] = $row;
				var $received = $row.find('input[name$="[qty_received]"]');
				return { key: key, at: at, received: $received.length ? $received.val() : $row.find('[data-received]').attr('data-received') };
			}).get();
			return { shown: shownOrder(rows), byKey: byKey };
		}

		function reorder(planned) {
			var p = planned || plan();
			var shown = p.shown;
			var byKey = p.byKey;
			$grid.children('tr.fh-cr-gone-head').remove();
			var groups = shown.came.concat(shown.gone).map(function (key) { return withFollowers(byKey[key]); });
			groups.forEach(function ($group, i) {
				$group.first().toggleClass('is-gone', i >= shown.came.length);
				$grid.append($group); // In order: the moves of rows that are already in place are harmless.
			});
			if (shown.gone.length) {
				var $head = $('<tr class="fh-cr-gone-head"><td></td></tr>');
				$head.find('td').attr('colspan', shownColumns()).text(fmt(t.didNotCome || 'Did not come · %d', shown.gone.length));
				$head.insertBefore(byKey[shown.gone[0]]);
			}
		}

		/* The boxes still needed before check-in: a faint red tone, its words, and the count beside Check in. */
		var $neededCount = null;
		function refreshNeeded() {
			var n = 0;
			var $first = null;
			$grid.children('tr.fh-cr-line').each(function () {
				var $row = $(this);
				var $tank = $row.find('select[name$="[tank_id]"]');
				var $size = $row.find('select[name$="[size_slug]"]');
				var plan = String(fieldEl($row).val() || '');
				var need = neededOf({
					received: $row.find('input[name$="[qty_received]"]').val(),
					doa: $row.find('input[name$="[qty_doa]"]').val(),
					tank: $tank.val(),
					split: plan !== '' && plan !== 'none' && partsOf($row).length > 0,
					size: $size.val(),
					linked: $row.hasClass('is-linked')
				});
				[[$tank, need.tank], [$size, need.size]].forEach(function (pair) {
					var $box = pair[0];
					if (!$box.length) {
						return;
					}
					$box.toggleClass('is-needed', pair[1]);
					if (pair[1]) {
						$box.attr({ title: t.needed || 'needed before check-in', 'aria-describedby': 'fh-cr-needed-words' });
					} else if ($box.attr('aria-describedby') === 'fh-cr-needed-words') {
						$box.removeAttr('title aria-describedby');
					}
				});
				if (need.tank || need.size) {
					n++;
					if (!$first) {
						$first = need.tank ? $tank : $size;
					}
				}
			});
			var $checkin = $order.find('.fh-cr-checkin');
			if (!$checkin.length) {
				return;
			}
			if (!$neededCount) {
				$neededCount = $('<a href="#" class="fh-cr-needed-count" aria-live="polite"></a>').insertAfter($checkin);
				$('<span id="fh-cr-needed-words" class="screen-reader-text"></span>').text(t.needed || 'needed before check-in').insertAfter($neededCount);
			}
			$neededCount.text(neededText(n, t)).prop('hidden', n === 0).data('first', $first);
		}
		/*
		 * The amber "N sci names to look up" (0.46.38.1) after a Save: the lines whose note still shows
		 * (a Sci name typed, "Use it" or "none" made it go), the link to the first of them.
		 */
		function refreshSciCount() {
			var $count = $order.find('.fh-cr-sci-count');
			if (!$count.length) {
				return;
			}
			var n = 0;
			var first = '';
			$grid.children('tr.fh-cr-line').each(function () {
				var $note = $(this).find('.fh-cr-sent');
				if ($note.length && !$note.prop('hidden')) {
					n++;
					first = first || String($(this).find('input[name$="[sci_name]"]').attr('id') || '');
				}
			});
			$count.text(sciLookText(n, t)).prop('hidden', n === 0);
			if (first) {
				$count.attr('href', '#' + first);
			}
		}
		// The count's link opens the Entry tab first: the Sci name boxes are not on Numbers.
		$order.on('click', '.fh-cr-sci-count', function (e) {
			var target = root.document.getElementById(String($(this).attr('href') || '').replace(/^#/, ''));
			if (!target) {
				return;
			}
			e.preventDefault();
			if ($order.attr('data-view') !== 'entry') {
				setView('entry');
				remember({ view: 'entry' });
			}
			target.scrollIntoView({ block: 'center' });
			target.focus();
		});

		$order.on('click', '.fh-cr-needed-count', function (e) {
			e.preventDefault();
			var $box = $(this).data('first');
			if ($box && $box.length) {
				$box[0].scrollIntoView({ block: 'center' });
				$box.trigger('focus');
			}
		});
		$order.on('input change', 'tr.fh-cr-line input, tr.fh-cr-line select, tr.fh-cr-split-row input, tr.fh-cr-split-row select', function () {
			refreshNeeded();
		});
		$order.on('click', '.fh-cr-split__none, .fh-cr-split__use, .fh-cr-split__ones, .fh-cr-split__remove, .fh-cr-split__add, .fh-cr-line-remove, .fh-cr-line-add', function () {
			root.setTimeout(refreshNeeded, 0);
		});

		/* The lines whose tank the check-in would pick itself (line numbers, as shown in #). */
		admin.autoTankLines = function () {
			var out = [];
			$grid.children('tr.fh-cr-line').each(function () {
				var $row = $(this);
				var plan = String(fieldEl($row).val() || '');
				var need = neededOf({
					received: $row.find('input[name$="[qty_received]"]').val(),
					doa: $row.find('input[name$="[qty_doa]"]').val(),
					tank: $row.find('select[name$="[tank_id]"]').val(),
					split: plan !== '' && plan !== 'none' && partsOf($row).length > 0,
					size: 'x',
					linked: $row.hasClass('is-linked') || !$row.find('select[name$="[tank_id]"]').length
				});
				if (need.tank) {
					out.push(parseInt($row.find('.fh-cr-line__num').text(), 10) || 0);
				}
			});
			return out.sort(function (a, b) { return a - b; });
		};

		/* Where the frozen headings end (the lines scroll under them). */
		function headBottom() {
			var head = $table.find('thead')[0];
			var bar = root.document.getElementById('wpadminbar');
			var below = bar ? bar.getBoundingClientRect().bottom : 0;
			return head ? Math.max(below, head.getBoundingClientRect().bottom) : below;
		}

		/* The line to keep in place, and where it is now. */
		function anchorNow(prefer, planned) {
			var $rows = $grid.children('tr.fh-cr-line');
			var gone = planned ? planned.shown.gone : null;
			var rects = $rows.map(function () {
				var r = this.getBoundingClientRect();
				var moved = !!gone && $(this).hasClass('is-gone') !== (gone.indexOf(keyOf($(this))) >= 0);
				return { top: r.top, bottom: r.bottom, moved: moved };
			}).get();
			var $pref = prefer ? $(prefer).closest('tr.fh-cr-line') : $();
			var i = placeAnchor(rects, $pref.length ? $rows.index($pref) : -1, headBottom(), root.innerHeight || 0);
			return i < 0 ? null : { row: $rows[i], top: rects[i].top };
		}

		function keepPlace(anchor) {
			if (anchor && anchor.row && anchor.row.isConnected) {
				root.scrollBy(0, anchor.row.getBoundingClientRect().top - anchor.top);
			}
		}

		/*
		 * After a successful Save (clean-room-admin.js triggers fhcr:saved): the page shows the saved
		 * state as a reload would — every open split editor folds back to its summary, the lines that
		 * did not come go to the bottom — and the owner stays at the same line, in the same field.
		 */
		$order.on('fhcr:saved', function () {
			var active = root.document.activeElement;
			var inGrid = active && $.contains($grid[0], active);
			var planned = plan();
			var anchor = anchorNow(inGrid ? active : (lastField && lastField.isConnected ? lastField : null), planned);
			var caret = inGrid && typeof active.selectionStart === 'number' ? [active.selectionStart, active.selectionEnd] : null;
			var panels = $grid.children('tr.fh-cr-split-row');
			foldAfterSave(panels.map(function () { return { offer: !!$(this).data('offer') }; }).get()).forEach(function (i) {
				close($(panels[i]).prev('tr.fh-cr-line'));
			});
			reorder(planned);
			refreshNeeded();
			refreshSciCount();
			keepPlace(anchor);
			if (inGrid && active.isConnected) {
				try {
					active.focus({ preventScroll: true });
					if (caret) {
						active.setSelectionRange(caret[0], caret[1]);
					}
				} catch (err) {
					// A box that takes no selection (a number box): focused is enough.
				}
			}
		});

		/* "Correct the fish…" reloads the page: it opens at the same line again. */
		var PLACE_KEY = 'fhCleanRoomPlace';
		admin.rememberPlace = function (lineId) {
			var $row = $grid.children('tr.fh-cr-line[data-line="' + String(parseInt(lineId, 10) || 0) + '"]');
			if (!$row.length) {
				return;
			}
			try {
				root.sessionStorage.setItem(PLACE_KEY, JSON.stringify({ order: orderId, line: String(lineId), top: $row[0].getBoundingClientRect().top, at: Date.now() }));
			} catch (err) {
				// No storage (a private window): the reload opens where the browser puts it.
			}
		};
		var place = null;
		try {
			place = JSON.parse(root.sessionStorage.getItem(PLACE_KEY) || 'null');
			root.sessionStorage.removeItem(PLACE_KEY);
		} catch (err) {
			place = null;
		}
		if (place && place.order === orderId && Date.now() - (place.at || 0) < 120000 && root.history && 'scrollRestoration' in root.history) {
			root.history.scrollRestoration = 'manual'; // The page puts the line back itself.
		} else {
			place = null;
		}

		reorder();

		// The plans that came with the page: the Tank cell says what each is.
		$grid.find('tr.fh-cr-line').each(function () {
			var parts = partsOf($(this));
			if (parts.length) {
				commit($(this), parts);
			}
		});
		if ($order.attr('data-view') === 'entry') {
			offerSplits();
		}
		refreshNeeded();
		if (place) {
			var $back = $grid.children('tr.fh-cr-line[data-line="' + String(parseInt(place.line, 10) || 0) + '"]');
			if ($back.length) {
				root.scrollBy(0, $back[0].getBoundingClientRect().top - (parseFloat(place.top) || 0));
			}
			root.setTimeout(function () {
				if (root.history) {
					root.history.scrollRestoration = 'auto';
				}
			}, 0);
		}
	});
})(typeof window !== 'undefined' ? window : globalThis, typeof jQuery !== 'undefined' ? jQuery : null);
