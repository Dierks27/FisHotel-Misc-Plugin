/**
 * The 4x6 invoice's buttons → straight to the Print Watcher (FisHotel Misc 0.46.25).
 *
 * The owner's Print Watcher prints every PDF that lands in ONE folder
 * (Documents → FisHotel-PrintQueue) on the printer its name starts with
 * (RX106HD_… = the label printer). A plain download goes to the Downloads
 * folder, which the Print Watcher does not watch. Batch Manager 10.36+
 * already puts Ship Day's files in that folder from the browser: its
 * assists/ship-day/print-watcher.js (window.FisHotelPrintWatcher) keeps the
 * folder chosen once on Ship Day ("Send to the printers") in this browser,
 * and writes a file there whole or not at all (writeWhole()). Misc loads
 * that same script on the pages with a print link (Invoice_Screens::enqueue())
 * and this one uses it:
 *
 *   - a click on a print link (the order screen's "Print 4x6 invoice", the
 *     Today page's "4x6 invoice #1234") fetches the file and writes it into
 *     that folder — nothing to download, nothing to move;
 *   - "Print 4x6 invoice" in Order actions, with its Apply button, does the
 *     same WITHOUT saving the order (a save from an out-of-date screen
 *     would put back what the screen still shows, e.g. an old status);
 *   - the orders list's bulk "Print 4x6 invoice": the list's own request
 *     (which answers with the one file of every order picked) is fetched
 *     and the file written there.
 *
 * When the browser cannot (no Batch script, a phone, no folder chosen, the
 * folder's permission refused) the click does what it did before — the file
 * downloads — and a line says why it will not print by itself. A file of the
 * same name still waiting in the folder is not sent again. Nothing is stored.
 *
 * Tested headless (node includes/sections/sticker-giveaway/tests/invoice-4x6.test.js).
 */
(function (root, factory) {
    var api = factory();
    if (typeof module === 'object' && module.exports) {
        module.exports = api;
    } else {
        root.FisHotelSticker4x6 = api;
        api.start(root);
    }
}(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    /** The admin-post action of a print link, the order action and the bulk action. */
    var ACTION = 'fishotel_sticker_invoice';
    /** The only names written into the Print Watcher's folder (Invoice_4x6::file_name()). */
    var NAME_OK = /^RX106HD_sticker[A-Za-z0-9_-]*\.pdf$/;

    var WORDS = {
        sending: 'Sending to the label printer…',
        sent: function (name) {
            return 'Sent to the Print Watcher (' + name + '). It prints on the label printer when the Print Watcher takes it.';
        },
        there: function (name) {
            return name + ' is already waiting in the Print Watcher\'s folder, so it was not sent again.';
        },
        download: 'Downloaded to this computer\'s Downloads folder, so it will not print by itself: choose the Print Watcher\'s folder once on Ship Day ("Send to the printers") in this browser.',
        unwritten: function (name) {
            return 'The Print Watcher\'s folder could not be written to, so ' + name + ' was downloaded instead.';
        }
    };

    /** True for a 4x6 print link: admin-post.php?action=fishotel_sticker_invoice&orders=… */
    function isPrintUrl(href, base) {
        try {
            var u = new URL(String(href), base);
            return /\/admin-post\.php$/.test(u.pathname) && u.searchParams.get('action') === ACTION && /^\d+(,\d+)*$/.test(u.searchParams.get('orders') || '');
        } catch (e) {
            return false;
        }
    }

    /** The file name the server gave (Content-Disposition), only when it is one of ours. */
    function fileNameOf(disposition) {
        var m = /filename="?([^";]+)"?/i.exec(String(disposition || ''));
        return m && NAME_OK.test(m[1]) ? m[1] : '';
    }

    /** Whether this browser can be given the Print Watcher's folder (Batch's own test: Chrome / Edge on a computer). */
    function canSend(pw, win) {
        try {
            return !!pw && typeof pw.supported === 'function' && pw.supported(win) === true;
        } catch (e) {
            return false;
        }
    }

    /**
     * The folder chosen on Ship Day, when this page may write in it. With
     * ask, the browser's own question is shown when needed (inside a click only).
     */
    async function folder(pw, win, ask) {
        if (!canSend(pw, win)) {
            return null;
        }
        var dir = await pw.handleStore(win.indexedDB).get();
        if (!dir) {
            return null;
        }
        return (await pw.permission(dir, !!ask)) === 'granted' ? dir : null;
    }

    /**
     * Fetch the file and put it in the Print Watcher's folder.
     *
     * @param {object}  deps    { pw (FisHotelPrintWatcher), win, fetch(url, init) }
     * @param {object}  request { url, init }
     * @param {boolean} ask     whether the browser may ask for the folder's permission (a click)
     * @return {Promise<object>} { result } — 'sent' / 'there' (with name), 'nofolder' (do the
     *   usual thing), 'page' (the answer is no file: show it, url), 'unwritten' (name, bytes: download them)
     */
    async function send(deps, request, ask) {
        var dir = await folder(deps.pw, deps.win, ask);
        if (!dir) {
            return { result: 'nofolder' };
        }
        var res;
        try {
            res = await deps.fetch(request.url, request.init || { credentials: 'same-origin' });
        } catch (e) {
            return { result: 'nofolder' };
        }
        var type = String(res.headers.get('Content-Type') || '');
        var name = fileNameOf(res.headers.get('Content-Disposition'));
        if (!res.ok || type.indexOf('application/pdf') !== 0 || !name) {
            return { result: 'page', url: res.url || request.url };
        }
        var bytes = new Uint8Array(await res.arrayBuffer());
        try {
            await deps.pw.writeWhole(dir, name, bytes, {});
            return { result: 'sent', name: name };
        } catch (e) {
            if (e && e.name === 'FileThereError') {
                return { result: 'there', name: name };
            }
            return { result: 'unwritten', name: name, bytes: bytes };
        }
    }

    /**
     * The request the orders list's form would make (bulk action), from its
     * fields: GET puts them in the address (as a browser does), POST in the body.
     *
     * @param {Array}  fields [[name, value], …] (the form's, and the button's)
     * @param {string} method the form's method
     * @param {string} target the form's address (resolved)
     * @return {object} { url, init }
     */
    function formRequest(fields, method, target, makeBody) {
        if (String(method || 'get').toLowerCase() === 'post') {
            return { url: target, init: { method: 'POST', credentials: 'same-origin', body: makeBody ? makeBody(fields) : fields } };
        }
        var u = new URL(target);
        u.search = new URLSearchParams(fields).toString();
        return { url: u.toString(), init: { credentials: 'same-origin' } };
    }

    /** The bulk "Print 4x6 invoice" of the orders list (legacy post[] / HPOS id[]), else null. */
    function bulkPick(form, button) {
        if (!form || !button || (button.id !== 'doaction' && button.id !== 'doaction2')) {
            return null;
        }
        var select = form.querySelector(button.id === 'doaction' ? 'select[name="action"]' : 'select[name="action2"]');
        if (!select || select.value !== ACTION || !form.querySelector('input[name="post[]"]:checked, input[name="id[]"]:checked')) {
            return null;
        }
        return select;
    }

    /* ── the page ──────────────────────────────────────────────── */

    function start(win) {
        if (!win || !win.document || typeof win.fetch !== 'function') {
            return;
        }
        var doc = win.document;
        var deps = {
            pw: win.FisHotelPrintWatcher || null,
            win: win,
            fetch: function (url, init) { return win.fetch(url, init); }
        };
        var busy = false;

        function say(near, text) {
            // A link among others (the Today line): the words go after all of them, not between two.
            near = near && near.closest ? (near.closest('.fh-today-line__links, .fh-tw-links') || near) : near;
            if (!near || !near.parentNode) {
                return;
            }
            var line = near.nextElementSibling;
            if (!line || !line.classList.contains('fh-sticker-4x6-status')) {
                line = doc.createElement('span');
                line.className = 'fh-sticker-4x6-status';
                line.setAttribute('role', 'status');
                line.style.display = 'block';
                line.style.margin = '4px 0';
                near.parentNode.insertBefore(line, near.nextSibling);
            }
            line.textContent = text;
        }

        // A download in a hidden frame: the screen stays as it is.
        function download(url) {
            var frame = doc.createElement('iframe');
            frame.style.display = 'none';
            frame.src = url;
            doc.body.appendChild(frame);
        }

        function saveBytes(bytes, name) {
            var link = doc.createElement('a');
            link.href = win.URL.createObjectURL(new win.Blob([bytes], { type: 'application/pdf' }));
            link.download = name;
            doc.body.appendChild(link);
            link.click();
            link.remove();
            win.setTimeout(function () { win.URL.revokeObjectURL(link.href); }, 60000);
        }

        async function run(near, request, usual, ask) {
            if (busy) {
                return;
            }
            busy = true;
            say(near, WORDS.sending);
            try {
                var r = await send(deps, request, ask);
                if (r.result === 'sent') {
                    say(near, WORDS.sent(r.name));
                } else if (r.result === 'there') {
                    say(near, WORDS.there(r.name));
                } else if (r.result === 'unwritten') {
                    saveBytes(r.bytes, r.name);
                    say(near, WORDS.unwritten(r.name));
                } else if (r.result === 'page') {
                    say(near, '');
                    win.location.assign(r.url);
                } else {
                    usual();
                    say(near, canSend(deps.pw, win) ? WORDS.download : '');
                }
            } catch (e) {
                usual();
                say(near, '');
            } finally {
                busy = false;
            }
        }

        // Print links: the order screen's button, the Today page's links, the notice's link.
        doc.addEventListener('click', function (e) {
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
                return;
            }
            var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
            if (!a || !isPrintUrl(a.href, win.location.href) || !canSend(deps.pw, win)) {
                return;
            }
            e.preventDefault();
            run(a, { url: a.href }, function () { download(a.href); }, true);
        });

        doc.addEventListener('submit', function (e) {
            var form = e.target;
            var button = e.submitter || null;
            if (!form || !form.querySelector) {
                return;
            }
            // Order actions → "Print 4x6 invoice" → Apply: print, do not save the order.
            var pick = form.querySelector('select[name="wc_order_action"]');
            var order = win.FisHotelSticker4x6Order;
            if (pick && pick.value === ACTION && order && order.url && button && button.classList && button.classList.contains('wc-reload')) {
                e.preventDefault();
                pick.value = '';
                if (!canSend(deps.pw, win)) {
                    download(order.url);
                    return;
                }
                run(button, { url: order.url }, function () { download(order.url); }, true);
                return;
            }
            // The orders list → bulk "Print 4x6 invoice" → Apply.
            if (!bulkPick(form, button) || !canSend(deps.pw, win)) {
                return;
            }
            e.preventDefault();
            var fields = [];
            new win.FormData(form).forEach(function (value, key) { fields.push([key, String(value)]); });
            if (button.name) {
                fields.push([button.name, button.value]);
            }
            var request = formRequest(fields, form.getAttribute('method'), new URL(form.getAttribute('action') || win.location.href, win.location.href).toString(), function (list) {
                var body = new win.FormData();
                list.forEach(function (pair) { body.append(pair[0], pair[1]); });
                return body;
            });
            run(button, request, function () { win.HTMLFormElement.prototype.submit.call(form); }, true);
        });
    }

    /**
     * The notice after an order was saved with "Print 4x6 invoice": to the
     * folder when this page may already write there (no click: no question),
     * else usual() (a download).
     */
    async function auto(link, usual) {
        var win = typeof window !== 'undefined' ? window : null;
        var r = { result: 'nofolder' };
        try {
            r = await send({ pw: win && win.FisHotelPrintWatcher, win: win, fetch: function (u, i) { return win.fetch(u, i); } }, { url: link.href }, false);
        } catch (e) { /* the usual way below */ }
        if (r.result === 'sent' || r.result === 'there') {
            var line = win.document.createElement('span');
            line.className = 'fh-sticker-4x6-status';
            line.textContent = ' ' + (r.result === 'sent' ? WORDS.sent(r.name) : WORDS.there(r.name));
            link.parentNode.appendChild(line);
            return r;
        }
        usual();
        return r;
    }

    return {
        ACTION: ACTION,
        WORDS: WORDS,
        isPrintUrl: isPrintUrl,
        fileNameOf: fileNameOf,
        canSend: canSend,
        folder: folder,
        send: send,
        formRequest: formRequest,
        bulkPick: bulkPick,
        auto: auto,
        start: start
    };
}));
