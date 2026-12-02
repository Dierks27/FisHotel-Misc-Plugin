/**
 * One FisHotel menu — the "Where is it?" box: at the top of the FisHotel
 * menu on every wp-admin page, and wide under the title of the Today and
 * Tools home pages (.fh-where-input, printed by the section).
 *
 * Type 2 or more letters: up to 6 pages, each with where it lives.
 * Enter opens the first (or the one picked with the arrow keys), Esc
 * closes the list. No server request: the word list is printed into the
 * page as window.fhWhere, already filtered to the pages that exist and
 * that this person may open (class-where.php). The ranking is the same as
 * Where::score() in PHP; tests/where.test.js holds both to the same cases.
 *
 * @package FisHotel\Misc\Sections\Menu
 */
(function () {
	'use strict';

	/** Lower case, the arrows of an old menu path as spaces, one space between words. */
	function norm(text) {
		return String(text === null || text === undefined ? '' : text)
			.toLowerCase()
			.replace(/[›→»>]/g, ' ')
			.replace(/\s+/g, ' ')
			.trim();
	}

	/** Start of the page name 100, exact word 90, name contains 80, start of a word 70, word contains 40. */
	function score(row, q) {
		if (q.length < 2) {
			return 0;
		}
		var label = norm(row.l);
		var s = 0;
		var at = label.indexOf(q);
		if (at === 0) {
			s = 100;
		} else if (at > -1) {
			s = 80;
		}
		(row.w || []).forEach(function (w) {
			if (w === q) {
				s = Math.max(s, 90);
			} else if (w.indexOf(q) === 0) {
				s = Math.max(s, 70);
			} else if (w.indexOf(q) > -1) {
				s = Math.max(s, 40);
			}
		});
		return s;
	}

	/** The best rows, best first; ties keep the list order. */
	function find(rows, query, max) {
		var q = norm(query);
		var scored = [];
		(rows || []).forEach(function (row, i) {
			var s = score(row, q);
			if (s > 0) {
				scored.push([s, i, row]);
			}
		});
		scored.sort(function (a, b) {
			return a[0] === b[0] ? a[1] - b[1] : b[0] - a[0];
		});
		return scored.slice(0, max || 6).map(function (x) {
			return x[2];
		});
	}

	/** Text for HTML. */
	function escape(text) {
		return String(text)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	/** One result as a link: its address, name and place all written as text. */
	function resultHtml(r, isPicked) {
		return '<a class="fh-r' + (isPicked ? ' is-picked' : '') + '" href="' + escape(r.u) + '"><b>' + escape(r.l) + '</b><small>' + escape(r.p) + '</small></a>';
	}

	var api = { norm: norm, score: score, find: find, escape: escape, resultHtml: resultHtml };
	if (typeof module !== 'undefined' && module.exports) {
		module.exports = api;
	}
	if (typeof document === 'undefined' || typeof window === 'undefined' || !window.fhWhere) {
		return;
	}

	var data = window.fhWhere;
	var text = data.text || {};
	var panel = null;
	var current = null;
	var results = [];
	var picked = 0;

	function close() {
		if (panel) {
			panel.style.display = 'none';
		}
		current = null;
	}

	function draw() {
		var html = '<div class="fh-h">' + escape(results.length ? text.heading : text.none) + '</div>';
		results.forEach(function (r, i) {
			html += resultHtml(r, i === picked);
		});
		panel.innerHTML = html;
	}

	function show(input) {
		if (!panel) {
			panel = document.createElement('div');
			panel.className = 'fh-where-panel';
			panel.setAttribute('role', 'listbox');
			panel.style.display = 'none';
			document.body.appendChild(panel);
		}
		if (input.value.trim().length < 2) {
			close();
			return;
		}
		current = input;
		results = find(data.rows, input.value, 6);
		picked = 0;
		draw();
		var rc = input.getBoundingClientRect();
		var width = Math.max(rc.width, 320);
		var left = rc.left + window.pageXOffset;
		if (left + width > document.documentElement.clientWidth - 8) {
			left = Math.max(8, document.documentElement.clientWidth - width - 8);
		}
		panel.style.width = width + 'px';
		panel.style.left = left + 'px';
		panel.style.top = (rc.bottom + window.pageYOffset + 4) + 'px';
		panel.style.display = 'block';
	}

	function bind(input) {
		input.setAttribute('autocomplete', 'off');
		input.addEventListener('input', function () {
			show(input);
		});
		input.addEventListener('focus', function () {
			show(input);
		});
		input.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') {
				close();
				return;
			}
			if (!results.length || current !== input) {
				return;
			}
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
				e.preventDefault();
				picked = (picked + (e.key === 'ArrowDown' ? 1 : results.length - 1)) % results.length;
				draw();
			} else if (e.key === 'Enter') {
				e.preventDefault();
				window.location.href = results[picked].u;
			}
		});
	}

	function menuBox() {
		var ul = document.querySelector('#toplevel_page_fishotel-misc ul.wp-submenu');
		if (!ul || ul.querySelector('.fh-where')) {
			return;
		}
		var li = document.createElement('li');
		li.className = 'fh-where';
		var input = document.createElement('input');
		input.type = 'search';
		input.className = 'fh-where-input fh-where-menu';
		input.placeholder = text.placeholder || '';
		input.setAttribute('aria-label', text.label || '');
		li.appendChild(input);
		var head = ul.querySelector('.wp-submenu-head');
		ul.insertBefore(li, head ? head.nextSibling : ul.firstChild);
	}

	function start() {
		menuBox();
		Array.prototype.forEach.call(document.querySelectorAll('input.fh-where-input'), bind);
		document.addEventListener('click', function (e) {
			if (panel && !panel.contains(e.target) && !(e.target.classList && e.target.classList.contains('fh-where-input'))) {
				close();
			}
		});
		window.addEventListener('resize', close);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
