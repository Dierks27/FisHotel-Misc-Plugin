/**
 * Clean Room admin — the temporary tanks on the Room Board and the To do
 * tab. Loaded after clean-room-admin.js with window.fhCleanRoomTemp
 * (ajaxUrl, action, nonce, i18n).
 *
 * Every write is one AJAX action (fishotel_cleanroom_temp) carrying an
 * `act` — the same acts the phone posts: setup, setup_edit, setup_steps,
 * takedown, todo_tick — and the To do tab's own two (0.46.38, not phone
 * acts): todo_reading (a copper reading in a block's water, any day) and
 * todo_dose ("Log this dose" on a dose to a level: the server works the
 * amount out again and logs it only when it is what the line showed —
 * the page posts what it showed, to compare). The server answers with the
 * sentence to show; the page then reloads on the room as it is, and the
 * answer of those two is shown again after the reload (0.46.38). And two
 * of 0.46.40: todo_amount (the amount typed on a per-gallon dose line) and
 * todo_shelf (a press on "On the shelf"). 0.46.44: log_late (a dose or
 * reading on the day it was done) and, on the History tab, log_edit,
 * log_remove and log_back (an entry of the tank log corrected).
 *
 * "Set up a temporary tank": choosing what it is for offers the treatment
 * schedules that carry that word first, and whichever schedule is picked
 * is shown — which steps, which medication, which days — before anything
 * is saved. The pure helpers (offer, previewLines, stepsFromRows) are
 * exported for tests/temp-tanks.test.js and the file skips the DOM
 * wiring when there is no jQuery.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

/* global module */
(function (root, $) {
	'use strict';

	/**
	 * The schedules a "what is it for" offers: the ones carrying that tag
	 * (whatever its case) first, the rest after. A tag no template carries
	 * offers none first.
	 *
	 * @param {Object[]} templates name, tags[].
	 * @param {string}   tag       What it is for.
	 * @return {{matching: string[], others: string[]}}
	 */
	function offer(templates, tag) {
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
	 * The rows of a schedule editor as the steps the server saves: rows
	 * without a name are left out. A day given by a rule (0.46.41) goes as
	 * when, with weekday, or with after_days and after — the place of the
	 * row it follows, here among the rows that are sent.
	 *
	 * @param {Object[]} rows label, kind, when, day, weekday, after_days, after, every, until, note (as typed).
	 * @return {Object[]}
	 */
	function stepsFromRows(rows) {
		var out = [];
		var places = {};
		(rows || []).forEach(function (row, at) {
			var label = String(row.label === null || typeof row.label === 'undefined' ? '' : row.label).replace(/^\s+|\s+$/g, '');
			if (label === '') {
				return;
			}
			var when = String(row.when || 'day');
			places[at] = String(out.length);
			out.push({
				label: label,
				kind: String(row.kind || 'other'),
				day: parseInt(row.day, 10) || 1,
				every: parseInt(row.every, 10) || 0,
				until: row.until === '' || row.until === null || typeof row.until === 'undefined' ? '' : (parseInt(row.until, 10) || ''),
				where: 'any',
				note: String(row.note === null || typeof row.note === 'undefined' ? '' : row.note)
			});
			if (when === 'weekday') {
				out[out.length - 1].when = when;
				out[out.length - 1].weekday = String(row.weekday || '');
			} else if (when === 'after') {
				out[out.length - 1].when = when;
				out[out.length - 1].after_days = String(row.after_days || '');
				out[out.length - 1].after = places.hasOwnProperty(row.after) ? places[row.after] : 'gone';
			}
		});
		return out;
	}

	/**
	 * What "Log this dose" posts (pure; 0.46.38): the place and the step,
	 * what the page knew (seen) and what its line showed (shown_*: the
	 * amount, the reading, the level, the gallons). The server works every
	 * number out again and only compares these: when its answer differs,
	 * it writes nothing and the page is reloaded.
	 *
	 * @param {function(string): (string|undefined)} attr The button's attribute by name.
	 * @return {Object}
	 */
	function doseFields(attr) {
		function get(name, fallback) {
			var value = attr(name);
			return String(value === null || typeof value === 'undefined' ? fallback : value);
		}
		return {
			act: 'todo_dose',
			scope: get('data-scope', 'system'),
			building: get('data-building', '0'),
			tank: get('data-tank', '0'),
			key: get('data-key', ''),
			label: get('data-label', ''),
			seen: get('data-seen', ''), // The latest dose of it in that water the page knew of.
			shown_dose: get('data-shown-dose', ''),
			shown_now: get('data-shown-now', ''),
			shown_target: get('data-shown-target', ''),
			shown_gallons: get('data-shown-gallons', '')
		};
	}

	/**
	 * What an answer to a missed line posts (pure; 0.46.39): the line (id),
	 * how the page showed it (sig — a page drawn before the line changed is
	 * refused), the answer (verb) and only the fields its form has.
	 *
	 * @param {function(string): (string|undefined)} attr  The form's attribute by name.
	 * @param {function(string): string}              field A field's value by name ('' when the form has none).
	 * @return {Object}
	 */
	function missedFields(attr, field) {
		function get(name) {
			var value = attr(name);
			return String(value === null || typeof value === 'undefined' ? '' : value);
		}
		var out = { act: 'todo_missed', verb: get('data-verb'), id: get('data-id'), sig: get('data-sig') };
		['date', 'amount', 'unit', 'value', 'reason'].forEach(function (name) {
			var value = field(name);
			if (value !== '') {
				out[name] = value;
			}
		});
		return out;
	}

	/**
	 * What an open dose line's boxes post (pure; 0.46.40): the place, the
	 * step, and per medication what is typed, what the line suggested and the
	 * latest dose of it the page knew of. "sure" is what the server asked
	 * about last (its `ask`): it goes through when the amounts are still
	 * those.
	 *
	 * @param {function(string): (string|undefined)} attr  The form's attribute by name.
	 * @param {Object[]}                             boxes med, value, suggested, unit, seen.
	 * @param {string}                               sure  The answer to the server's question ('' = none).
	 * @return {Object}
	 */
	function amountFields(attr, boxes, sure) {
		function get(name, fallback) {
			var value = attr(name);
			return String(value === null || typeof value === 'undefined' ? fallback : value);
		}
		var out = {
			act: 'todo_amount',
			scope: get('data-scope', 'system'),
			building: get('data-building', '0'),
			tank: get('data-tank', '0'),
			key: get('data-key', ''),
			label: get('data-label', ''),
			amounts: {},
			shown: shownFields(boxes),
			seen: {}
		};
		(boxes || []).forEach(function (box) {
			out.amounts[box.med] = String(box.value).replace(/^\s+|\s+$/g, '');
			out.seen[box.med] = String(box.seen || '');
		});
		if (sure) {
			out.sure = String(sure);
		}
		return out;
	}

	/**
	 * What a line's boxes suggested, medication => "5.1 g" (pure; 0.46.40):
	 * a box with nothing suggested says its unit alone.
	 *
	 * @param {Object[]} boxes med, suggested, unit.
	 * @return {Object}
	 */
	function shownFields(boxes) {
		var out = {};
		(boxes || []).forEach(function (box) {
			out[box.med] = (box.suggested !== '' ? box.suggested + ' ' : '') + box.unit;
		});
		return out;
	}

	/**
	 * Whether an amount in a line's boxes is another one than suggested
	 * (pure; 0.46.40): Done then logs it. 5.10 is 5.1; an emptied box is a
	 * change too (the server asks how much).
	 *
	 * @param {Object[]} boxes value, suggested.
	 * @return {boolean}
	 */
	function amountChanged(boxes) {
		return (boxes || []).some(function (box) {
			var typed = String(box.value).replace(/^\s+|\s+$/g, '');
			var suggested = String(box.suggested);
			if (typed === suggested) {
				return false;
			}
			return typed === '' || suggested === '' || !(Number(typed) === Number(suggested));
		});
	}

	/**
	 * What a press on the panel "On the shelf" posts (pure; 0.46.40): what is
	 * done to which item, the revision the page showed, and the form's own
	 * fields.
	 *
	 * @param {function(string): (string|undefined)} attr   The form's attribute by name.
	 * @param {Object}                               fields Its fields by name.
	 * @return {Object}
	 */
	function shelfFields(attr, fields) {
		var out = { act: 'todo_shelf', verb: String(attr('data-verb') || ''), item: String(attr('data-item') || ''), rev: String(attr('data-rev') || '0') };
		Object.keys(fields || {}).forEach(function (name) {
			var value = String(fields[name] === null || typeof fields[name] === 'undefined' ? '' : fields[name]).replace(/^\s+|\s+$/g, '');
			out[name] = value;
		});
		return out;
	}

	/**
	 * What a button of a day says (pure; 0.46.44): "Log dose for 12-29-26".
	 * With no day chosen the line stands in its place.
	 *
	 * @param {string}   say "Log dose for %s".
	 * @param {string}   ymd The day, YYYY-MM-DD.
	 * @param {Function} us  Turns it into MM-DD-YY.
	 * @return {string}
	 */
	function lateSay(say, ymd, us) {
		return String(say).replace('%s', /^\d{4}-\d{2}-\d{2}$/.test(String(ymd)) ? us(ymd) : '…');
	}

	/**
	 * What a dose or reading of an earlier day posts (pure; 0.46.44): the
	 * water the page showed, the day, and what: a line of the list (its
	 * medications with what is typed), a copper reading, or what is picked in
	 * the folded line. "sure" is what the server asked about last.
	 *
	 * @param {function(string): (string|undefined)} attr  The form's attribute by name.
	 * @param {Object}                               typed day, what (picked), boxes: med, value, unit.
	 * @param {string}                               sure  The answer to the server's question ('' = none).
	 * @return {Object}
	 */
	function lateFields(attr, typed, sure) {
		function get(name) {
			var value = attr(name);
			return String(value === null || typeof value === 'undefined' ? '' : value);
		}
		function trim(value) {
			return String(value === null || typeof value === 'undefined' ? '' : value).replace(/^\s+|\s+$/g, '');
		}
		var boxes = typed.boxes || [];
		var first = boxes[0] || {};
		var out = { act: 'log_late', what: get('data-what'), scope: get('data-scope'), building: get('data-building'), tank: get('data-tank'), water: get('data-water'), day: String(typed.day || '') };
		if (out.what === 'line') {
			out.key = get('data-key');
			out.amounts = {};
			out.units = {};
			boxes.forEach(function (box) {
				out.amounts[box.med] = trim(box.value);
				out.units[box.med] = String(box.unit || '');
			});
		} else {
			if (out.what === 'pick') {
				out.what = String(typed.what || '');
				out.foot = '1'; // Pressed at the foot of the block: the answer stands there.
			}
			if (out.what.indexOf('step:') === 0) {
				out.key = out.what.slice(5); // A line of the schedule: ticked for that day, no amount.
				out.what = 'step';
			} else if (out.what === 'reading') {
				out.value = trim(first.value);
			} else {
				out.amount = trim(first.value);
				out.unit = String(first.unit || '');
			}
		}
		if (sure) {
			out.sure = String(sure);
		}
		return out;
	}

	/**
	 * What a change of an entry posts (pure; 0.46.44): the entry, how the page
	 * showed it (sig), the form's own fields, and the page of the log it came
	 * from.
	 *
	 * @param {function(string): (string|undefined)} attr   The form's (or the button's) attribute by name.
	 * @param {Object}                               fields Its fields by name.
	 * @param {string}                               act    log_edit | log_remove | log_back.
	 * @return {Object}
	 */
	function logFields(attr, fields, act) {
		var out = { act: act };
		['id', 'sig', 'from', 'water', 'show', 'lp', 'sure'].forEach(function (name) {
			var value = attr('data-' + name);
			if (value !== null && typeof value !== 'undefined' && value !== '') {
				out[name] = String(value);
			}
		});
		Object.keys(fields || {}).forEach(function (name) {
			out[name] = String(fields[name] === null || typeof fields[name] === 'undefined' ? '' : fields[name]);
		});
		return out;
	}

	/**
	 * Whether a refused answer asks for the page to be reloaded (pure;
	 * 0.46.38): a To do line that is out of date. The answer is kept by the
	 * server and shown again after the reload.
	 *
	 * @param {Object} res The answer (an AJAX body, or the failed request with responseJSON).
	 * @return {boolean}
	 */
	function answerReloads(res) {
		var body = res && res.responseJSON ? res.responseJSON : res;
		return !!(body && body.data && body.data.reload);
	}

	var api = {
		offer: offer,
		previewLines: previewLines,
		stepsFromRows: stepsFromRows,
		doseFields: doseFields,
		missedFields: missedFields,
		amountFields: amountFields,
		shownFields: shownFields,
		amountChanged: amountChanged,
		shelfFields: shelfFields,
		lateSay: lateSay,
		lateFields: lateFields,
		logFields: logFields,
		answerReloads: answerReloads
	};

	root.fhCleanRoomTempHelpers = api;

	if (typeof module !== 'undefined' && module.exports) {
		module.exports = api;
	}

	if (!$) {
		return;
	}

	var cfg = root.fhCleanRoomTemp || {};
	var i18n = cfg.i18n || {};

	function say($status, ok, message) {
		if (!ok) {
			$('.fh-cr-flash').remove(); // Refused: the answer of the press before, kept across the reload, is not this one's.
		}
		$status.removeClass('is-ok is-error').addClass(ok ? 'is-ok' : 'is-error').text(message);
	}

	/* The page again — or the one the server names (0.46.44: back to To do, or to the log without the open entry). */
	function follow(url) {
		if (!url || String(url).split('#')[0] === String(root.location.href).split('#')[0]) {
			root.location.reload();
			return;
		}
		root.location.href = url;
	}

	function post(fields, $status, $buttons) {
		var data = $.extend({ action: cfg.action, nonce: cfg.nonce }, fields);
		if ($buttons) {
			$buttons.prop('disabled', true);
		}
		return $.post(cfg.ajaxUrl || root.ajaxurl, data)
			.done(function (res) {
				if (!res || !res.success) {
					say($status, false, (res && res.data && res.data.message) || i18n.error || 'Something went wrong.');
					if (answerReloads(res)) {
						root.setTimeout(function () { root.location.reload(); }, 700); // Out of date: the answer is shown again after it.
						return;
					}
					if ($buttons) {
						$buttons.prop('disabled', false);
					}
					return;
				}
				say($status, true, ((res.data && res.data.message) || '') + ' ' + (i18n.reloading || 'Reloading…'));
				root.setTimeout(function () { follow(res.data && res.data.url); }, 700);
			})
			.fail(function (res) {
				say($status, false, (res && res.responseJSON && res.responseJSON.data && res.responseJSON.data.message) || i18n.error || 'Something went wrong.');
				if (answerReloads(res)) {
					// A To do line out of date (0.46.38): the server kept the sentence; the page shows it again,
					// at the top and beside the block, with the line as it is now.
					root.setTimeout(function () { root.location.reload(); }, 700);
					return;
				}
				if ($buttons) {
					$buttons.prop('disabled', false);
				}
			});
	}

	$(function () {
		var $form = $('.fh-cr-temp-form');
		var $status = $('.fh-cr-temp-status');
		var templates = [];
		try {
			templates = JSON.parse($form.attr('data-templates') || '[]') || [];
		} catch (e) {
			templates = [];
		}

		function purpose() {
			return $.trim($form.find('.fh-cr-temp-purpose-text').val() || '');
		}

		function templateByName(name) {
			for (var i = 0; i < templates.length; i++) {
				if (templates[i].name === name) {
					return templates[i];
				}
			}
			return null;
		}

		/* The treatment choices for what it is for: the schedules carrying that word first. */
		function rebuildTreatment() {
			var $select = $form.find('.fh-cr-temp-template');
			var before = $select.val();
			var offered = offer(templates, purpose());
			$select.empty();
			function add($host, names) {
				names.forEach(function (name) {
					$host.append($('<option></option>').attr('value', name).text(name));
				});
			}
			if (offered.matching.length) {
				add($('<optgroup></optgroup>').attr('label', i18n.usedFor || 'Used for this').appendTo($select), offered.matching);
				add($('<optgroup></optgroup>').attr('label', i18n.others || 'Other schedules').appendTo($select), offered.others);
				$select.append($('<option></option>').attr('value', '').text(i18n.noTreatment || 'No treatment, just watching'));
				$select.val(offered.matching[0]);
			} else {
				$select.append($('<option></option>').attr('value', '').text(i18n.noTreatment || 'No treatment, just watching'));
				add($select, offered.others);
				$select.val(before && templateByName(before) ? before : '');
			}
			renderPreview(!offered.matching.length && purpose() !== '');
		}

		/* What the chosen schedule does — before anything is saved. */
		function renderPreview(nothingMarked) {
			var $box = $form.find('.fh-cr-temp-preview').empty();
			var template = templateByName($form.find('.fh-cr-temp-template').val());
			if (nothingMarked) {
				$('<p class="fh-cr-sub"></p>').text((i18n.noneForTag || 'No schedule is marked "%s" yet.').replace('%s', purpose())).appendTo($box);
			}
			if (!template) {
				$('<p class="fh-cr-sub"></p>').text(i18n.justFeeding || 'Only the daily feeding, while fish are in it.').appendTo($box);
				return;
			}
			$('<p class="fh-cr-sub"></p>').text((i18n.whatItDoes || 'What it does:') + ' ' + template.name).appendTo($box);
			var $list = $('<ul class="fh-cr-temp-preview__list"></ul>').appendTo($box);
			previewLines(template).forEach(function (line) {
				$('<li></li>').text(line).appendTo($list);
			});
			$('<li class="fh-cr-muted"></li>').text(i18n.feedingToo || 'plus the daily feeding').appendTo($list);
		}

		$(document).on('click', '.fh-cr-temp-open', function () {
			var slot = $(this).data('slot');
			$form.prop('hidden', false);
			if (slot) {
				$form.find('[name="slot"]').val(String(slot));
			}
			rebuildTreatment();
			$form.find('[name="name"]').trigger('focus');
			if ($form.length && $form[0].scrollIntoView) {
				$form[0].scrollIntoView({ block: 'center' });
			}
		});

		$form.on('click', '.fh-cr-temp-cancel', function () {
			$form.prop('hidden', true);
		});

		$form.on('change', '.fh-cr-temp-purpose', function () {
			var value = $(this).val();
			var $text = $form.find('.fh-cr-temp-purpose-text');
			if (value === '__other') {
				$text.val('').prop('hidden', false).trigger('focus');
			} else {
				$text.val(value).prop('hidden', true);
			}
			rebuildTreatment();
		});

		$form.on('input', '.fh-cr-temp-purpose-text', rebuildTreatment);

		$form.on('change', '.fh-cr-temp-template', function () {
			renderPreview(false);
		});

		$form.on('submit', function (e) {
			e.preventDefault();
			post({
				act: 'setup',
				slot: $form.find('[name="slot"]').val() || '',
				name: $form.find('[name="name"]').val() || '',
				purpose: purpose(),
				kind: $form.find('[name="kind"]:checked').val() || '',
				gallons: $form.find('[name="gallons"]').val() || '',
				template: $form.find('[name="template"]').val() || '',
				start_date: $form.find('[name="start_date"]').val() || '',
				note: $form.find('[name="note"]').val() || ''
			}, $status, $form.find('button'));
			return false;
		});

		/* A setup's card: its panels, Edit, its own schedule, Take down. */
		$(document).on('click', '.fh-cr-temp-toggle', function () {
			var $card = $(this).closest('.fh-cr-tank--temp');
			var name = $(this).data('panel');
			$card.find('.fh-cr-temp-panel').each(function () {
				var $panel = $(this);
				$panel.prop('hidden', $panel.data('panel') !== name || !$panel.prop('hidden'));
			});
		});

		/*
		 * Which setup a card's write is about: the one the page was showing
		 * (its id, and for an edit the token of what it was) — never
		 * "whatever stands in that slot now".
		 */
		function setupOf($inside) {
			var $card = $inside.closest('.fh-cr-tank--temp');
			return {
				tank: $card.data('tank'),
				setup_id: String($card.attr('data-setup') || ''),
				seen: String($card.attr('data-seen') || '')
			};
		}

		$(document).on('submit', '.fh-cr-temp-edit', function (e) {
			e.preventDefault();
			var $panel = $(this);
			post($.extend(setupOf($panel), {
				act: 'setup_edit',
				name: $panel.find('[name="name"]').val() || '',
				purpose: $panel.find('[name="purpose"]').val() || '',
				gallons: $panel.find('[name="gallons"]').val() || '',
				start_date: $panel.find('[name="start_date"]').val() || '',
				note: $panel.find('[name="note"]').val() || ''
			}), $status, $panel.find('button'));
			return false;
		});

		$(document).on('click', '.fh-cr-temp-step-remove', function () {
			var $table = $(this).closest('table');
			$(this).closest('tr').remove();
			$table.trigger('fhStepRows');
		});

		$(document).on('click', '.fh-cr-temp-step-add', function () {
			var $body = $(this).closest('.fh-cr-temp-steps').find('tbody');
			var dayCell = $(this).closest('.fh-cr-temp-steps').find('template.fh-cr-step-day').html() || '<input type="number" class="fh-cr-input fh-cr-input--num" data-field="day" min="1" max="120" value="1">';
			var $row = $('<tr class="fh-cr-temp-step" data-when="day">' +
				'<td><input type="text" class="fh-cr-input" data-field="label" maxlength="80"></td>' +
				'<td><select class="fh-cr-input" data-field="kind"><option value="feed">feed</option><option value="dose" selected>dose</option><option value="test">test</option><option value="water_change">water change</option><option value="other">other</option></select></td>' +
				'<td>' + dayCell + '</td>' +
				'<td data-head="' + (i18n.every || 'Every') + '"><input type="number" class="fh-cr-input fh-cr-input--num" data-field="every" aria-label="' + (i18n.every || 'Every') + '" min="0" max="60" value="0"></td>' +
				'<td data-head="' + (i18n.until || 'Until') + '"><input type="number" class="fh-cr-input fh-cr-input--num" data-field="until" aria-label="' + (i18n.until || 'Until') + '" min="1" max="120"><small class="fh-cr-stepday__until">' + (i18n.daysInAll || 'days in all') + '</small></td>' +
				'<td data-head="' + (i18n.hint || 'Hint') + '"><input type="text" class="fh-cr-input" data-field="note" aria-label="' + (i18n.hint || 'Hint') + '" maxlength="200"></td>' +
				'<td><button type="button" class="button button-small fh-cr-temp-step-remove">&times;</button></td>' +
				'</tr>');
			$body.append($row);
			$body.closest('table').trigger('fhStepRows');
			$row.find('input').first().trigger('focus');
		});

		$(document).on('submit', '.fh-cr-temp-steps', function (e) {
			e.preventDefault();
			var $panel = $(this);
			var $said = $panel.find('.fh-cr-temp-steps__said'); // By its button: the area's own line can be far up the page.
			$said.text('');
			daysLine($panel, null); // A box left by the press on Save asked for the days: Save answers now, nothing after it.
			post($.extend(setupOf($panel), {
				act: 'setup_steps',
				op: 'save',
				steps: stepsFromRows(rowsOf($panel))
			}), $status.add($said), $panel.find('button')).fail(function () {
				daysLine($panel, ''); // Refused: no days that look saved.
			});
			return false;
		});

		function rowsOf($panel) {
			return $panel.find('tr.fh-cr-temp-step').map(function () {
				var row = {};
				$(this).find('[data-field]').each(function () {
					row[$(this).data('field')] = $(this).val();
				});
				return row;
			}).get();
		}

		/*
		 * "In this tank: …" under a tank's schedule (0.46.41): the days of the
		 * rows as they stand now, worked out by the server; nothing is saved.
		 * One counter for the page: an answer to an older question is dropped.
		 */
		var daysAsk = 0;
		var daysTimer = null;

		/* Drops every question still open; text null leaves the line as it is. */
		function daysLine($panel, text, wrong) {
			daysAsk++;
			root.clearTimeout(daysTimer);
			if (text !== null) {
				$panel.find('.fh-cr-days-line').text(text).toggleClass('is-error', !!wrong);
			}
		}

		function askDays($panel) {
			$panel.find('.fh-cr-temp-steps__said').text(''); // Something was changed since.
			var ruled = $panel.find('.fh-cr-stepday__how').filter(function () {
				return this.value === 'weekday' || this.value === 'after';
			});
			if (!ruled.length) {
				daysLine($panel, '');
				return;
			}
			daysLine($panel, null);
			daysTimer = root.setTimeout(function () {
				var mine = ++daysAsk;
				var answer = function (text, wrong) {
					if (mine === daysAsk) {
						daysLine($panel, text, wrong);
					}
				};
				$.post(cfg.ajaxUrl || root.ajaxurl, $.extend({ action: cfg.action, nonce: cfg.nonce }, setupOf($panel), {
					act: 'setup_steps',
					op: 'preview',
					steps: stepsFromRows(rowsOf($panel))
				})).done(function (res) {
					var data = (res && res.success && res.data) || {};
					answer(data.line ? (data.fine ? (i18n.inThisTank || 'In this tank:') + ' ' : '') + data.line : '', !data.fine);
				}).fail(function () {
					answer(''); // Not known: no old days in its place.
				});
			}, 350);
		}

		$(document).on('input change', '.fh-cr-temp-steps .fh-cr-steps input, .fh-cr-temp-steps .fh-cr-steps select', function () {
			askDays($(this).closest('.fh-cr-temp-steps'));
		});

		$(document).on('fhStepRows', '.fh-cr-temp-steps .fh-cr-steps', function () {
			askDays($(this).closest('.fh-cr-temp-steps')); // A row was added or taken away.
		});

		$(document).on('click', '.fh-cr-temp-down', function () {
			var $card = $(this).closest('.fh-cr-tank--temp');
			if (!root.confirm((i18n.confirmDown || 'Take %s down?').replace('%s', String($card.data('name') || '')))) {
				return;
			}
			post($.extend(setupOf($card), { act: 'takedown' }), $status, $card.find('button'));
		});

		/* The To do tab: one tick per line — for the whole system, or for one tank. */
		$(document).on('click', '.fh-cr-todo-tick', function () {
			var $button = $(this);
			var $amount = $button.closest('li').find('.fh-cr-amount');
			if ($amount.length && !$button.hasClass('fh-cr-todo-tank') && amountChanged(boxesOf($amount))) {
				postAmount($amount); // Another amount in the box: Done logs it, never throws it away (0.46.40).
				return;
			}
			post({
				act: 'todo_tick',
				scope: $button.data('scope'),
				building: $button.data('building') || 0,
				tick_tank: $button.data('tank') || 0,
				key: String($button.attr('data-key') || ''), // As written: .data() would turn "12" into a number.
				kind: String($button.attr('data-kind') || ''),
				label: String($button.attr('data-label') || ''),
				shown: $amount.length ? shownFields(boxesOf($amount)) : {} // What the line suggested, for what is on the shelf.
			}, $('.fh-cr-todo-status'), $button.add($amount.find('button, input')));
		});

		/* The amount boxes of a per-gallon dose line (0.46.40). */
		function boxesOf($form) {
			return $form.find('.fh-cr-amount__value').map(function () {
				var $box = $(this);
				return {
					med: String($box.attr('data-med') || ''),
					value: String($box.val() || ''),
					suggested: String($box.attr('data-suggested') || ''),
					unit: String($box.attr('data-unit') || ''),
					seen: String($box.attr('data-seen') || '')
				};
			}).get();
		}

		/* Log dose — and Done with another amount in the box. A question (more than 1.5 times the suggestion …) goes through when the same amounts are pressed again. */
		function postAmount($form) {
			post(amountFields(function (name) { return $form.attr(name); }, boxesOf($form), $form.attr('data-sure') || ''), $('.fh-cr-todo-status').add($form.find('.fh-cr-amount__said')), $form.closest('li').find('button, input'))
				.fail(function (res) {
					var data = res && res.responseJSON && res.responseJSON.data ? res.responseJSON.data : {};
					if (data.ask) {
						$form.attr('data-sure', String(data.ask));
					}
				});
		}

		$(document).on('submit', '.fh-cr-amount', function (e) {
			e.preventDefault();
			postAmount($(this));
			return false;
		});

		/* On the shelf (0.46.40): one form per press. */
		$(document).on('submit', '.fh-cr-shelf__form', function (e) {
			e.preventDefault();
			var $form = $(this);
			var fields = {};
			$form.find('[name]').each(function () {
				fields[$(this).attr('name')] = $(this).val();
			});
			post(shelfFields(function (name) { return $form.attr(name); }, fields), $('.fh-cr-shelf__status'), $('.fh-cr-shelf').find('button, input, select'));
			return false;
		});

		/* Another medication picked: the units it may be typed in. */
		$(document).on('change', '.fh-cr-shelf__pick', function () {
			var units = String($(this).find('option:selected').attr('data-units') || '').split(' ');
			var $units = $(this).closest('form').find('.fh-cr-shelf__units').empty();
			units.forEach(function (unit) {
				$('<option></option>').attr('value', unit).text(unit).appendTo($units);
			});
		});

		/* The To do tab (0.46.38): a copper reading in a block's water, any day. The server reads it as the phone's reading. */
		$(document).on('submit', '.fh-cr-reading', function (e) {
			e.preventDefault();
			var $form = $(this);
			post({
				act: 'todo_reading',
				scope: String($form.attr('data-scope') || 'system'),
				building: String($form.attr('data-building') || '0'),
				tank: String($form.attr('data-tank') || '0'),
				value: String($form.find('.fh-cr-reading__value').val() || '')
			}, blockStatus($form), $form.find('button, input'));
			return false;
		});

		/* "Log this dose": the server works the amount out again and logs it only when it is what the line showed. */
		$(document).on('click', '.fh-cr-todo-dose', function () {
			var $button = $(this);
			post(doseFields(function (name) { return $button.attr(name); }), blockStatus($button), $button.closest('li').find('button'));
		});

		/* An answer to a missed line (0.46.39): the server works the line out again and writes only while it is open. */
		$(document).on('submit', '.fh-cr-missed__form', function (e) {
			e.preventDefault();
			var $form = $(this);
			post(missedFields(function (name) { return $form.attr(name); }, function (name) {
				var $field = $form.find('[name="' + name + '"]');
				return $field.length ? String($field.val() || '') : '';
			}), $('.fh-cr-todo-status'), $form.closest('li').find('button, input'));
			return false;
		});

		/* "Take back" an answer of the last days (0.46.39): it is open again. */
		$(document).on('click', '.fh-cr-missed-off', function () {
			var $button = $(this);
			post({ act: 'todo_missed', verb: 'off', row: String($button.attr('data-row') || '') }, $('.fh-cr-todo-status'), $button);
		});

		/* A dose or reading on the day it was done (0.46.44): the button says the day chosen. */
		function lateButton($form) {
			$form.find('.fh-cr-late__log').text(lateSay($form.attr('data-say') || '%s', $form.find('.fh-cr-late__day').val() || '', function (ymd) {
				return root.fhDates ? root.fhDates.us(ymd) : ymd;
			}));
		}

		/* Another thing picked in the folded line: its units, or none for a copper reading; a line of the schedule has no amount. */
		function lateUnits($form) {
			var $what = $form.find('.fh-cr-late__what option:selected');
			var units = String($what.attr('data-units') || '').split(' ').filter(Boolean);
			var $unit = $form.find('.fh-cr-late__unit').empty().prop('hidden', !units.length);
			units.forEach(function (unit) {
				$('<option></option>').attr('value', unit).text(unit).appendTo($unit);
			});
			$unit.val(String($what.attr('data-unit') || ''));
			$form.find('.fh-cr-late__amount').closest('.fh-cr-late__box').prop('hidden', String($what.val() || '').indexOf('step:') === 0);
		}

		$(document).on('input change', '.fh-cr-late__day', function () {
			lateButton($(this).closest('form'));
		});

		$(document).on('change', '.fh-cr-late__what', function () {
			lateUnits($(this).closest('form'));
		});

		$('.fh-cr-late').each(function () {
			lateButton($(this)); // A page kept by the browser has its own day in the box.
			if ($(this).find('.fh-cr-late__what').length) {
				lateUnits($(this));
			}
		});

		/* The answer kept in a block: the page comes back where it was scrolled to, so it is brought in sight when it is not. */
		var kept = $('.fh-cr-late__kept').get(0);
		if (kept && kept.scrollIntoView) {
			$(root).on('load', function () {
				root.setTimeout(function () { kept.scrollIntoView({ block: 'nearest' }); }, 0);
			});
		}

		$(document).on('submit', '.fh-cr-late', function (e) {
			e.preventDefault();
			var $form = $(this);
			var typed = {
				day: $form.find('.fh-cr-late__day').val() || '',
				what: $form.find('.fh-cr-late__what').val() || '',
				boxes: $form.find('.fh-cr-late__amount').map(function () {
					var $unit = $(this).closest('.fh-cr-late__box').find('.fh-cr-late__unit');
					return { med: String($(this).attr('data-med') || ''), value: $(this).val() || '', unit: $unit.length ? $unit.val() || '' : String($(this).attr('data-unit') || '') };
				}).get()
			};
			askable($form, post(lateFields(function (name) { return $form.attr(name); }, typed, $form.attr('data-sure') || ''), $('.fh-cr-todo-status').add($form.find('.fh-cr-late__said')), $form.closest('.fh-cr-todo-block').find('button, input, select')));
			return false;
		});

		/* A question goes through when the same press comes again. */
		function askable($from, request) {
			request.fail(function (res) {
				var data = res && res.responseJSON && res.responseJSON.data ? res.responseJSON.data : {};
				if (data.ask) {
					$from.attr('data-sure', String(data.ask));
				}
			});
		}

		/* An entry of the log changed or removed (History), or put back (History and To do; 0.46.44). */
		$(document).on('submit', '.fh-cr-log-form', function (e) {
			e.preventDefault();
			var $form = $(this);
			var fields = {};
			$form.find('[name]').each(function () {
				fields[$(this).attr('name')] = $(this).val();
			});
			askable($form, post(logFields(function (name) { return $form.attr(name); }, fields, String($form.attr('data-act') || '')), $('.fh-cr-log-status'), $form.find('button, input, select, textarea')));
			return false;
		});

		$(document).on('click', '.fh-cr-log-back', function () {
			var $button = $(this);
			var here = $('.fh-cr-todo-status').length > 0;
			askable($button, post($.extend(logFields(function (name) { return $button.attr(name); }, {}, 'log_back'), here ? { from: 'todo' } : {}), here ? $('.fh-cr-todo-status') : $('.fh-cr-log-status'), $button));
		});

		/* The answer of a desk write: at the top of the tab and beside the block's reading row (.fh-cr-said, 0.46.38). */
		function blockStatus($from) {
			var $block = $from.closest('.fh-cr-todo-block');
			$block.find('.fh-cr-said-kept').remove(); // The last answer kept across a reload goes.
			return $('.fh-cr-todo-status').add($block.find('.fh-cr-said'));
		}
	});
})(typeof window !== 'undefined' ? window : globalThis, typeof jQuery !== 'undefined' ? jQuery : null);
