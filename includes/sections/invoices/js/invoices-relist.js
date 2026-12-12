/**
 * The cancel dialog — "put this invoice's fish back for sale?" — at the
 * moment an invoice is cancelled: the Withdraw and Trash buttons of the
 * Invoices section (invoices-admin.js calls fhRelistAsk()), the "Move to
 * Trash" link on an invoice product's screen and the row "Trash" link of
 * one in Products (bound here), and an invoice's page ("Choose which fish
 * go back on sale…", for an invoice already cancelled).
 *
 * It lists the invoice's fish lines (fish, size, how many, which tank)
 * with a tick each — ticked as the server says, never a line it says
 * cannot be — and three buttons: "Put the ticked fish back for sale",
 * "Leave the shop stock as it is", and Cancel (closes it, cancels
 * nothing). The answer travels with the cancel itself; the server checks
 * the capability and the invoice's own nonce again and works out what
 * each line can put back once more. Without this script every cancel
 * still works, and the question waits: with its buttons on the Invoices
 * pages and on Today, as one quiet line that links there elsewhere.
 *
 * The pure helpers at the top are exported for the node test.
 *
 * @package FisHotel\Misc\Sections\Invoices
 */

/* global jQuery, fhRelist, module */
(function (root, $) {
	'use strict';

	var CHOICES = ['put', 'leave'];

	/**
	 * A WordPress link with the dialog's answer added (the Trash link
	 * keeps its own action and nonce).
	 *
	 * @param {string} url    Link.
	 * @param {string} choice put|leave.
	 * @param {number[]} ids  The ticked lines.
	 * @param {string} nonce  The invoice's nonce.
	 * @return {string}
	 */
	function withAnswer(url, choice, ids, nonce) {
		var text = String(url || '');
		var hash = '';
		var at = text.indexOf('#');
		if (at > -1) {
			hash = text.slice(at);
			text = text.slice(0, at);
		}
		var pick = CHOICES.indexOf(choice) > -1 ? choice : 'leave';
		var lines = pick === 'put' ? (ids || []).map(function (id) { return parseInt(id, 10); }).filter(function (id) { return id > 0; }) : [];
		var add = 'fh_relist=' + encodeURIComponent(pick) +
			'&fh_relist_lines=' + encodeURIComponent(lines.join(',')) +
			'&fh_relist_nonce=' + encodeURIComponent(String(nonce || ''));
		return text + (text.indexOf('?') > -1 ? '&' : '?') + add + hash;
	}

	/**
	 * The ticked lines: by default (picked null) the ones the server ticks;
	 * otherwise the ones the person ticked — never one that cannot be.
	 *
	 * @param {Object[]} rows   The dialog's rows.
	 * @param {Object|null} picked line id → ticked.
	 * @return {number[]}
	 */
	function ticked(rows, picked) {
		return (rows || []).filter(function (row) {
			if (!row.can_tick) {
				return false;
			}
			return picked ? !!picked[row.line_id] : !!row.ticked;
		}).map(function (row) {
			return row.line_id;
		});
	}

	/**
	 * The fish the ticked lines put back.
	 *
	 * @param {Object[]} rows Rows.
	 * @param {number[]} ids  Ticked line ids.
	 * @return {number}
	 */
	function fishCount(rows, ids) {
		var n = 0;
		(rows || []).forEach(function (row) {
			if (row.can_tick && ids.indexOf(row.line_id) > -1) {
				n += parseInt(row.back, 10) || 0;
			}
		});
		return n;
	}

	/**
	 * What a click on an invoice's Trash link does: 'pass' (not an invoice:
	 * WordPress does its own thing), 'block' (the dialog is being asked for
	 * already — a double click never trashes without the question), 'ask'.
	 *
	 * @param {number}  product The invoice product.
	 * @param {string}  href    The link.
	 * @param {boolean} busy    The dialog is on its way.
	 * @return {string}
	 */
	function clickAction(product, href, busy) {
		if (!product || !href) {
			return 'pass';
		}
		return busy ? 'block' : 'ask';
	}

	/**
	 * What each button of the dialog answers: put (the ticked lines), leave
	 * (no lines), and anything else — Cancel, Escape, a click outside —
	 * cancels nothing.
	 *
	 * @param {string}   button put|leave|cancel.
	 * @param {Object[]} rows   Rows.
	 * @param {Object}   picked line id → ticked.
	 * @param {string}   nonce  The invoice's nonce.
	 * @return {Object}
	 */
	function answerFor(button, rows, picked, nonce) {
		if (button === 'put') {
			return { choice: 'put', ids: ticked(rows, picked), nonce: nonce };
		}
		if (button === 'leave') {
			return { choice: 'leave', ids: [], nonce: nonce };
		}
		return { cancel: true };
	}

	var api = { withAnswer: withAnswer, ticked: ticked, fishCount: fishCount, clickAction: clickAction, answerFor: answerFor };
	if (typeof module !== 'undefined' && module.exports) {
		module.exports = api;
	}
	if (!$ || !root.document) {
		return;
	}

	/* ============================================================== */
	/*  The page                                                       */
	/* ============================================================== */

	var cfg = root.fhRelist || {};

	function t(key) {
		return (cfg.i18n && cfg.i18n[key]) || key;
	}

	function fill(text, value) {
		return String(text).replace('%s', String(value));
	}

	/**
	 * Ask the server what the dialog shows.
	 *
	 * @param {Object} who id or product.
	 * @return {jQuery.Deferred}
	 */
	function preview(who) {
		return $.post(cfg.ajaxUrl, $.extend({ action: 'fishotel_invoices_relist_preview', nonce: cfg.nonce }, who));
	}

	/**
	 * Show the dialog. Resolves { choice, ids, nonce }, or { cancel: true }.
	 *
	 * @param {Object} ask  The preview.
	 * @param {string} mode trash|withdraw|after.
	 * @return {jQuery.Deferred}
	 */
	function dialog(ask, mode) {
		var done = $.Deferred();
		var rows = ask.rows || [];
		var picked = {};
		var opener = root.document.activeElement;
		rows.forEach(function (row) {
			picked[row.line_id] = !!(row.can_tick && row.ticked);
		});

		var head = mode === 'withdraw' ? t('headWithdraw') : (mode === 'after' ? t('headAfter') : t('headTrash'));
		var intro = mode === 'withdraw' ? t('introWithdraw') : (mode === 'after' ? t('introAfter') : t('introTrash'));
		var $overlay = $('<div class="fh-relist-overlay">');
		var $box = $('<div class="fh-relist-dialog" role="dialog" aria-modal="true" aria-labelledby="fh-relist-head">').appendTo($overlay);
		$('<h2 id="fh-relist-head" class="fh-relist-head">').text(head).appendTo($box);
		if (ask.title) {
			$('<p class="fh-relist-title">').text(ask.title).appendTo($box);
		}
		$('<p class="fh-relist-intro">').text(intro).appendTo($box);
		(ask.notes || []).forEach(function (note) {
			$('<p class="fh-relist-note">').text(note).appendTo($box);
		});

		var $list = $('<ul class="fh-relist-lines">').appendTo($box);
		rows.forEach(function (row) {
			var $li = $('<li class="fh-relist-line">').toggleClass('is-off', !row.can_tick).appendTo($list);
			var $label = $('<label class="fh-relist-label">').appendTo($li);
			var $tick = $('<input type="checkbox" class="fh-relist-tick">')
				.prop('checked', picked[row.line_id])
				.prop('disabled', !row.can_tick)
				.attr('data-line', row.line_id)
				.appendTo($label);
			var $text = $('<span class="fh-relist-text">').appendTo($label);
			$('<strong class="fh-relist-fish">').text(row.name).appendTo($text);
			var meta = [];
			if (row.size && String(row.name).indexOf(row.size) === -1) {
				meta.push(t('colSize') + ' ' + row.size);
			}
			meta.push(t('colQty') + ': ' + row.qty);
			meta.push(row.tank ? fill(t('tank'), row.tank) : t('noTank'));
			if (row.can_tick) {
				meta.push(fill(t('putsBack'), row.back));
			}
			$('<span class="fh-relist-meta">').text(meta.join(' · ')).appendTo($text);
			if (row.why) {
				var $why = $('<span class="fh-relist-why">').text(row.why).appendTo($li);
				if (row.by_hand && row.edit_url) {
					$why.append(' ');
					$('<a target="_blank" rel="noopener">').attr('href', row.edit_url).text(t('setByHand')).appendTo($why);
				}
			}
			$tick.on('change', function () {
				picked[row.line_id] = $tick.prop('checked');
				count();
			});
		});

		var $foot = $('<div class="fh-relist-foot">').appendTo($box);
		var $put = $('<button type="button" class="button button-primary fh-relist-put">').appendTo($foot);
		var $leave = $('<button type="button" class="button fh-relist-leave">').text(t('leave')).appendTo($foot);
		var $cancel = $('<button type="button" class="button-link fh-relist-cancel">').text(t('cancel')).appendTo($foot);
		$('<p class="fh-relist-small">').text(t('cancelNote')).appendTo($box);

		function count() {
			var ids = ticked(rows, picked);
			var n = fishCount(rows, ids);
			$put.text(n > 0 ? fill(t('putN'), n) : t('put')).prop('disabled', n <= 0);
		}

		function close(result) {
			$(root.document).off('keydown.fhRelist');
			$overlay.remove();
			if (opener && opener.focus) {
				opener.focus();
			}
			done.resolve(result);
		}

		$put.on('click', function () {
			close(answerFor('put', rows, picked, ask.nonce));
		});
		$leave.on('click', function () {
			close(answerFor('leave', rows, picked, ask.nonce));
		});
		$cancel.on('click', function () {
			close(answerFor('cancel'));
		});
		$overlay.on('click', function (event) {
			if (event.target === $overlay[0]) {
				close(answerFor('cancel'));
			}
		});
		$(root.document).on('keydown.fhRelist', function (event) {
			if (event.key === 'Escape') {
				close(answerFor('cancel'));
			}
			if (event.key === 'Tab') {
				var $f = $box.find('button:not(:disabled), input:not(:disabled), a[href]');
				var first = $f.first()[0];
				var last = $f.last()[0];
				if (event.shiftKey && root.document.activeElement === first) {
					event.preventDefault();
					last.focus();
				} else if (!event.shiftKey && root.document.activeElement === last) {
					event.preventDefault();
					first.focus();
				}
			}
		});

		count();
		$overlay.appendTo(root.document.body);
		($put.prop('disabled') ? $leave : $put).trigger('focus');
		return done.promise();
	}

	/**
	 * Ask, for one invoice. Resolves the dialog's answer, { skip: true }
	 * when there is nothing to ask (not an invoice built here, paid, no
	 * fish), or rejects when the server could not be asked.
	 *
	 * @param {Object} opts mode, id or product.
	 * @return {jQuery.Deferred}
	 */
	function ask(opts) {
		var out = $.Deferred();
		var who = opts.id ? { id: opts.id } : { product: opts.product };
		preview(who).done(function (reply) {
			var data = reply && reply.success ? reply.data : null;
			if (!data) {
				out.reject();
				return;
			}
			if (!data.ask) {
				out.resolve({ skip: true });
				return;
			}
			dialog(data, opts.mode || 'trash').done(function (answer) {
				out.resolve(answer);
			});
		}).fail(function () {
			out.reject();
		});
		return out.promise();
	}

	root.fhRelistAsk = ask;
	root.fhRelistWithAnswer = withAnswer;

	// The product screen's "Move to Trash" and the row "Trash" link of an invoice product.
	$(root.document).on('click', 'a[data-fh-relist-product], #delete-action a.submitdelete', function (event) {
		var $link = $(this);
		var product = parseInt($link.attr('data-fh-relist-product') || (($link.closest('#delete-action').length && cfg.product) || 0), 10);
		var href = $link.attr('href');
		var act = clickAction(product, href, !!$link.data('fhRelistBusy'));
		if (act === 'pass') {
			return;
		}
		event.preventDefault(); // A second click while the dialog is on its way is stopped too: never a Trash without the question.
		if (act === 'block') {
			return;
		}
		$link.data('fhRelistBusy', true);
		ask({ mode: 'trash', product: product }).done(function (answer) {
			$link.data('fhRelistBusy', false);
			if (answer.cancel) {
				return;
			}
			root.location.href = answer.skip ? href : withAnswer(href, answer.choice, answer.ids, answer.nonce);
		}).fail(function () {
			$link.data('fhRelistBusy', false);
			if (root.confirm(t('fallbackTrash'))) {
				root.location.href = href;
			}
		});
	});

	// An invoice already cancelled: its page's "Choose which fish go back on sale…".
	function openAfter($button) {
		var id = $button.attr('data-id');
		var $status = $button.siblings('.fh-relist-status');
		ask({ mode: 'after', id: id }).done(function (answer) {
			if (answer.cancel || answer.skip) {
				return;
			}
			$button.prop('disabled', true);
			$status.text(t('working'));
			$.post(cfg.ajaxUrl, {
				action: 'fishotel_invoices_relist',
				nonce: cfg.nonce,
				id: id,
				fh_relist: answer.choice,
				fh_relist_lines: answer.ids.join(','),
				fh_relist_nonce: answer.nonce
			}).done(function (reply) {
				$status.text((reply && reply.data && reply.data.message) || '');
				root.setTimeout(function () { root.location.reload(); }, 900);
			}).fail(function (xhr) {
				$button.prop('disabled', false);
				$status.text((xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) || t('error'));
			});
		}).fail(function () {
			$status.text(t('error'));
		});
	}

	$(root.document).on('click', '.fh-relist-open', function () {
		openAfter($(this));
	});

	$(function () {
		if (/[?&]relist=1(&|$)/.test(String(root.location.search)) && $('.fh-relist-open').length) {
			openAfter($('.fh-relist-open').first());
		}
	});
}(this, typeof jQuery !== 'undefined' ? jQuery : null));
