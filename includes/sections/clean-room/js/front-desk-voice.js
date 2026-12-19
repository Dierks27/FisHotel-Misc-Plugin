/**
 * Voice check (0.46.38.1) — the Front Desk's practice screen for a
 * hands-free "Okay Finn" later on. Opened with ?fh_front_desk=1&voice=1
 * (the tank picker's "Voice check (practice)" link); inlined into the
 * page before js/front-desk.js only for that address, and mounted by it
 * with its own tools (el, t, header, bar, button).
 *
 * It answers one question on the owner's own phone in the fish room:
 * can this phone keep listening? Start listening, the words heard live,
 * the wake phrase caught and the "almost" ones, the command a tiny reader
 * understood, whether the screen was kept on, how often the browser
 * stopped and was restarted, the listening time, whether it heard itself
 * read the command back, what this browser is missing, and a report to
 * copy. Practice only: this screen makes no request and saves nothing —
 * the reader runs here, in the page. While it listens the phone's browser
 * sends the sound to its maker's speech service, as "Say a bag" does.
 *
 * Three parts:
 *  - the reader (tokens, findWake, readCommand, readBack, overlap) — pure;
 *  - the session (session(env)) — listening, restarts, the give-up after
 *    5 quick stops, page hidden = stop, wake phrase → command → yes;
 *    everything it needs from the browser is handed in (env), so
 *    tests/front-desk-voice.test.js drives it with a faked recogniser and
 *    a clock of its own;
 *  - the screen (mount(kit)) — draws the cards once and repaints them
 *    from the session.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

/* global module */
(function (root) {
	'use strict';

	var api = {};

	/* The page's words (the Front Desk's i18n, Front_Desk::voice_i18n()); the fallback outside the page. */
	var words = null;
	function t(key, fallback) {
		return words && typeof words[key] === 'string' && words[key] !== '' ? words[key] : fallback;
	}
	function fmt(text) {
		var args = Array.prototype.slice.call(arguments, 1);
		var i = 0;
		return String(text).replace(/%(\d+\$)?[sd]/g, function (m, pos) {
			var v = pos ? args[parseInt(pos, 10) - 1] : args[i++];
			return v === undefined ? '' : String(v);
		});
	}

	/* ---------------------------------------------------------------- */
	/*  The reader: wake phrases and one command (practice only)         */
	/* ---------------------------------------------------------------- */

	var NUMBER_WORDS = {
		zero: 0, one: 1, won: 1, two: 2, to: 2, too: 2, three: 3, four: 4, 'for': 4, five: 5, six: 6, seven: 7,
		eight: 8, ate: 8, nine: 9, ten: 10, eleven: 11, twelve: 12
	};

	/* The practice's stand-in for the bag sheet's largest inch choice: "24 inch" above it is asked about. */
	var LARGEST_INCH = 12;

	/* Keep a-z, 0-9, "." and "/"; anything else becomes a space (a loop, not a pattern: the text may hold any letter). */
	function keepPlain(s) {
		var out = '';
		for (var i = 0; i < s.length; i++) {
			var c = s.charAt(i);
			var code = s.charCodeAt(i);
			out += (code >= 97 && code <= 122) || (code >= 48 && code <= 57) || c === '.' || c === '/' ? c : ' ';
		}
		return out;
	}

	/**
	 * The words of a sentence: lower case, inch marks to "inch", the rest
	 * of the punctuation to spaces.
	 *
	 * @param {string} text
	 * @return {string[]}
	 */
	function tokens(text) {
		var s = String(text || '').toLowerCase();
		['\u2033', '\u201d', '\u201c', '\'\'', '"'].forEach(function (mark) {
			s = s.split(mark).join(' inch ');
		});
		s = s.replace(/(\d)-?inch(es)?\b/g, '$1 inch');
		s = s.replace(/(\d)\s*in\b\.?/g, '$1 in');
		s = s.split('o.k.').join('okay');
		s = keepPlain(s);
		s = s.replace(/(\D)\.|\.(\D)|\.$/g, '$1 $2');
		return s.split(/\s+/).filter(function (w) { return w !== ''; });
	}

	/* The wake phrases, each a list of word choices. "fine" and "thin" are never Finn: they are "almost". */
	var WAKES = {
		finn: { name: 'Okay Finn', first: ['okay', 'ok', 'okey', 'hey'], second: ['finn', 'fin', 'phin', 'finns'], near: ['fine', 'thin', 'find', 'fun', 'friend', 'then', 'fins', 'fen', 'flynn', 'fan'] },
		hotel: { name: 'Hey Fish Hotel', first: ['hey', 'okay', 'ok', 'hi'], second: ['fishotel', 'fishhotel'], pair: ['fish', 'hotel'], near: ['fish'] },
		listen: { name: 'Finn, listen', first: ['finn', 'fin', 'phin'], second: ['listen', 'listens'], near: ['lesson', 'listing', 'glisten'] }
	};

	function wakeName(kind) {
		var keys = { finn: 'vcWakeFinn', hotel: 'vcWakeHotel', listen: 'vcWakeListen' };
		return t(keys[kind] || keys.finn, (WAKES[kind] || WAKES.finn).name);
	}

	/**
	 * Where the wake phrase ends in the words (at = -1: not there); near =
	 * a near miss ("okay fine") was seen.
	 *
	 * @param {string[]} list
	 * @param {string}   kind finn | hotel | listen
	 * @return {{at: number, near: boolean}}
	 */
	function findWake(list, kind) {
		var w = WAKES[kind] || WAKES.finn;
		var i;
		for (i = 0; i < list.length - 1; i++) {
			if (w.first.indexOf(list[i]) === -1) {
				continue;
			}
			if (w.second.indexOf(list[i + 1]) !== -1) {
				return { at: i + 2, near: false };
			}
			if (w.pair && list[i + 1] === w.pair[0] && list[i + 2] === w.pair[1]) {
				return { at: i + 3, near: false };
			}
		}
		for (i = 0; i < list.length - 1; i++) {
			if (w.first.indexOf(list[i]) !== -1 && w.near.indexOf(list[i + 1]) !== -1) {
				return { at: -1, near: true };
			}
		}
		return { at: -1, near: false };
	}

	function numberOf(word) {
		if (/^\d+(\.\d+)?$/.test(word)) {
			return parseFloat(word);
		}
		if (/^\d+\/\d+$/.test(word)) {
			var p = word.split('/');
			return +p[1] ? (+p[0]) / (+p[1]) : null;
		}
		return Object.prototype.hasOwnProperty.call(NUMBER_WORDS, word) ? NUMBER_WORDS[word] : null;
	}

	var LEADS = ['confirmed', 'confirm', 'received', 'receive', 'check', 'checked', 'checking'];
	var FILLERS = ['a', 'an', 'the', 'of', 'please', 'um', 'uh'];

	function titleCase(s) {
		return s.replace(/\b[a-z]/g, function (c) { return c.toUpperCase(); });
	}

	/**
	 * "confirmed received 2 4 inch purple firefish in tank 521" →
	 * { kind: 'bag', count, countSaid, inches, name, tank, split }; also
	 * yes, no / cancel, undo, and "… did not come".
	 *
	 * @param {string[]} list The words after the wake phrase.
	 * @return {Object}
	 */
	function readCommand(list) {
		var w = list.slice();
		while (w.length && ['please', 'um', 'uh', 'so', 'and', 'the'].indexOf(w[0]) !== -1) {
			w.shift();
		}
		if (!w.length) {
			return { kind: 'empty' };
		}
		var first = w[0];
		if (w.length <= 2 && (first === 'yes' || first === 'yeah' || first === 'yep')) {
			return { kind: 'yes' };
		}
		if (w.length <= 2 && (first === 'no' || first === 'cancel' || first === 'stop' || first === 'nope')) {
			return { kind: 'no' };
		}
		if (w.length <= 2 && first === 'undo') {
			return { kind: 'undo' };
		}
		var said = w.join(' ');
		var notCame = / did ?n.?t come$| did not come$| never came$/.test(said);
		var lead = [];
		while (w.length && (LEADS.indexOf(w[0]) !== -1 || (w[0] === 'in' && lead.length && lead[lead.length - 1] === 'check'))) {
			lead.push(w.shift());
		}
		if (notCame) {
			var nameWords = w.join(' ').replace(/ (did ?n.?t|did not|never) come?$| never came$/, '').split(' ').filter(function (x) { return FILLERS.indexOf(x) === -1 && numberOf(x) === null; });
			return { kind: 'not_came', name: titleCase(nameWords.join(' ')) };
		}
		// The tank: the number after "tank", or a last number of three figures.
		var tank = null;
		var tankAt = w.lastIndexOf('tank');
		if (tankAt !== -1 && w[tankAt + 1] && /^\d+$/.test(w[tankAt + 1])) {
			tank = w[tankAt + 1];
			w.splice(tankAt, 2);
		} else if (w.length && /^\d{3}$/.test(w[w.length - 1])) {
			tank = w.pop();
		}
		while (w.length && (w[w.length - 1] === 'in' || w[w.length - 1] === 'into' || w[w.length - 1] === 'to' || FILLERS.indexOf(w[w.length - 1]) !== -1 || w[w.length - 1] === 'tank')) {
			w.pop();
		}
		// Halves: "4 and a half", "4 1/2", "4.5".
		for (var i = 0; i < w.length; i++) {
			if (numberOf(w[i]) !== null && w[i + 1] === 'and' && (w[i + 2] === 'a' || w[i + 2] === 'one') && w[i + 3] === 'half') {
				w.splice(i, 4, String(numberOf(w[i]) + 0.5));
			} else if (numberOf(w[i]) !== null && /^\d+\/\d+$/.test(w[i + 1] || '')) {
				w.splice(i, 2, String(numberOf(w[i]) + numberOf(w[i + 1])));
			}
		}
		// The size: a number followed by an inch word.
		var inchAt = -1;
		for (var k = 1; k < w.length; k++) {
			if ((w[k] === 'inch' || w[k] === 'inches' || w[k] === 'in') && numberOf(w[k - 1]) !== null) {
				inchAt = k;
				break;
			}
		}
		var count = null;
		var inches = null;
		var countSaid = false;
		var split = null;
		var nameStart = 0;
		if (inchAt !== -1) {
			inches = numberOf(w[inchAt - 1]);
			var before = w.slice(0, inchAt - 1).filter(function (x) { return x !== 'of'; });
			var c = before.length ? before[before.length - 1] : null;
			if (c !== null && numberOf(c) !== null) {
				count = numberOf(c);
				countSaid = true;
			} else if (c === 'a' || c === 'an') {
				count = 1;
				countSaid = true;
			}
			nameStart = inchAt + 1;
			// The trap: "two four inch" heard as "24 inch".
			var raw = w[inchAt - 1];
			if (!countSaid && /^\d\d$/.test(raw) && inches > LARGEST_INCH && raw.charAt(0) !== '0' && raw.charAt(1) !== '0') {
				split = { count: +raw.charAt(0), inches: +raw.charAt(1) };
			}
		} else if (w.length && numberOf(w[0]) !== null) {
			count = numberOf(w[0]);
			countSaid = true;
			nameStart = 1;
		}
		var name = w.slice(nameStart).filter(function (x) { return FILLERS.indexOf(x) === -1 && x !== 'fish'; }).join(' ');
		return {
			kind: 'bag',
			lead: lead.join(' '),
			count: count === null ? 1 : count,
			countSaid: countSaid,
			inches: inches,
			name: titleCase(name),
			tank: tank,
			split: split
		};
	}

	function inchText(n) {
		if (n === null || n === undefined) {
			return t('vcNoSize', 'no size said');
		}
		return fmt(t('vcInches', '%s in'), Math.round(n * 10) / 10);
	}

	/**
	 * The read-back in plain words: "2 fish · 4 in · Purple Firefish · Tank 521".
	 *
	 * @param {Object} cmd readCommand()'s answer.
	 * @return {string} '' for anything that is not a bag or "did not come".
	 */
	function readBack(cmd) {
		if (cmd.kind === 'not_came') {
			return fmt(t('vcNotCame', 'Did not come: %s'), cmd.name || t('vcWhichFish', 'which fish?'));
		}
		if (cmd.kind !== 'bag') {
			return '';
		}
		return fmt(t('vcFish', '%s fish'), cmd.count) + (cmd.countSaid ? '' : ' ' + t('vcCountNotSaid', '(count not said)')) + ' · ' + inchText(cmd.inches) + ' · ' +
			(cmd.name || t('vcWhichFish', 'which fish?')) + ' · ' + (cmd.tank ? fmt(t('vcTank', 'Tank %s'), cmd.tank) : t('vcNoTank', 'no tank said'));
	}

	/* Two or more words of three letters or more in common: what it heard was its own read-back. */
	function overlap(heard, said) {
		var a = tokens(heard);
		var b = tokens(said);
		if (!a.length || !b.length) {
			return false;
		}
		return a.filter(function (w) { return w.length > 2 && b.indexOf(w) !== -1; }).length >= 2;
	}

	function numberName(n) {
		var names = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine'];
		return names[n] || String(n);
	}

	/* ---------------------------------------------------------------- */
	/*  The session                                                      */
	/* ---------------------------------------------------------------- */

	/** A stop less than this long after its start is a quick stop. */
	var QUICK_STOP_MS = 1500;
	/** After this many quick stops in a row it gives up. */
	var GIVE_UP_AFTER = 5;
	/** How long "yes" is waited for after a read-back. */
	var YES_MS = 10000;
	/** How long it stays awake after a wake phrase said alone. */
	var AWAKE_MS = 8000;

	/**
	 * The listening session.
	 *
	 * @param {Object} env What it needs from the browser:
	 *   SR (the recogniser's constructor, or null), now(), setTimeout(fn, ms),
	 *   isHidden(), wakeLock (navigator.wakeLock or null), synth
	 *   (speechSynthesis or null), Utterance (SpeechSynthesisUtterance or
	 *   null), secure (an https address), clock(ms) → "14:02:11",
	 *   onChange() (repaint).
	 * @return {Object} { st, start, stop, toggle, heard, setWake, setReadAloud, setKeepOn, hidden, listenedMs, missing, report }
	 */
	function session(env) {
		var st = {
			on: false,
			rec: null,
			wake: 'finn',
			readAloud: false,
			keepOn: true,
			stateKind: 'off',
			stateText: t('vcNotListening', 'Not listening'),
			stateNote: t('vcTapStart', 'Tap Start listening. The phone asks to use the microphone the first time.'),
			heard: '',
			heardInterim: false,
			wakeCount: 0,
			nearCount: 0,
			command: t('vcNothingYet', 'Nothing yet. Say the wake phrase, then for example: "confirmed received 2 four inch purple firefish in tank 521".'),
			commandLit: false,
			split: null,
			splitNote: '',
			yesNote: '',
			flash: 0,
			lockText: t('vcLockNotYet', 'Kept the screen on: not yet'),
			lockKind: '',
			stops: 0,
			restarts: 0,
			failures: 0,
			startedAt: 0,
			listened: 0,
			awakeUntil: 0,
			waitingYesUntil: 0,
			lastReadBack: '',
			speakingUntil: 0,
			selfHeard: 0,
			selfTests: 0,
			selfText: t('vcSelfNotYet', 'Heard itself talking: not tested yet (tick "Read it back aloud").'),
			lock: null,
			log: [],
			recStartedAt: 0,
			quickStops: 0
		};

		function changed() {
			if (env.onChange) {
				env.onChange();
			}
		}

		function log(text) {
			st.log.unshift(env.clock(env.now()) + '  ' + text);
			if (st.log.length > 40) {
				st.log.length = 40;
			}
		}

		function setState(kind, text, note) {
			st.stateKind = kind;
			st.stateText = text;
			st.stateNote = note || '';
		}

		function listeningNote() {
			return fmt(t('vcSayWake', 'Say "%s", then the command.'), wakeName(st.wake));
		}

		/* ---- Keeping the screen on ---- */
		function takeLock() {
			if (!st.keepOn) {
				st.lockText = t('vcLockOff', 'Kept the screen on: no (the tick is off)');
				st.lockKind = '';
				return;
			}
			if (!env.wakeLock || !env.wakeLock.request) {
				st.lockText = t('vcLockCannot', 'Kept the screen on: no — this browser cannot');
				st.lockKind = '';
				return;
			}
			var asked;
			try {
				asked = env.wakeLock.request('screen');
			} catch (e) {
				asked = null;
			}
			if (!asked || typeof asked.then !== 'function') {
				st.lockText = t('vcLockRefused', 'Kept the screen on: no — refused (battery saver?)');
				st.lockKind = 'bad';
				return;
			}
			asked.then(function (lock) {
				if (!st.on) {
					try { lock.release(); } catch (e) { /* already gone */ }
					return;
				}
				st.lock = lock;
				st.lockText = t('vcLockYes', 'Kept the screen on: yes');
				st.lockKind = 'good';
				if (lock.addEventListener) {
					lock.addEventListener('release', function () {
						st.lock = null;
						st.lockText = fmt(t('vcLockStopped', 'Kept the screen on: stopped at %s'), env.clock(env.now())) + (env.isHidden() ? ' ' + t('vcPageHiddenShort', '(page hidden)') : '');
						st.lockKind = 'warn';
						changed();
					});
				}
				changed();
			}, function (e) {
				st.lockText = fmt(t('vcLockNo', 'Kept the screen on: no — %s (battery saver?)'), e && e.name ? e.name : t('vcRefused', 'refused'));
				st.lockKind = 'bad';
				changed();
			});
		}

		function dropLock() {
			if (st.lock) {
				var lock = st.lock;
				st.lock = null;
				try { lock.release(); } catch (e) { /* already gone */ }
			}
		}

		/* ---- Listening ---- */
		function errorWords(code) {
			switch (code) {
				case 'no-speech': return ' ' + t('vcErrNoSpeech', '(nothing said for a while)');
				case 'network': return ' ' + t('vcErrNetwork', '(no internet: this browser sends the sound to a server)');
				case 'not-allowed': return ' ' + t('vcErrNotAllowed', '(microphone refused — allow it in the browser settings)');
				case 'service-not-allowed': return ' ' + t('vcErrService', '(speech service off — on an iPhone, Siri or Dictation must be on)');
				case 'audio-capture': return ' ' + t('vcErrNoMic', '(no microphone)');
				case 'aborted': return ' ' + t('vcErrAborted', '(stopped)');
				default: return '';
			}
		}

		function newRec() {
			var rec = new env.SR();
			rec.lang = 'en-US';
			rec.continuous = true; // Chrome on Android ignores this: it stops after each sentence.
			rec.interimResults = true;
			rec.maxAlternatives = 3;
			rec.onstart = function () {
				if (rec !== st.rec || !st.on) {
					return;
				}
				setState('listening', t('vcListening', 'Listening'), listeningNote());
				changed();
			};
			rec.onresult = function (e) {
				if (rec === st.rec) {
					onResult(e);
				}
			};
			rec.onerror = function (e) {
				if (rec !== st.rec) {
					return;
				}
				var code = e && e.error ? e.error : 'unknown';
				log(t('vcError', 'Error:') + ' ' + code + errorWords(code));
				if (code === 'not-allowed' || code === 'service-not-allowed' || code === 'audio-capture') {
					stop(t('vcMicNotAllowed', 'The microphone is not allowed') + errorWords(code) + '.');
				}
				changed();
			};
			rec.onend = function () {
				if (rec === st.rec) {
					onEnd();
				}
			};
			return rec;
		}

		function startRec() {
			try {
				st.rec = newRec();
				st.rec.start();
				st.recStartedAt = env.now();
				if (!st.startedAt) {
					st.startedAt = env.now();
				}
				return true;
			} catch (e) {
				log(fmt(t('vcCouldNotStart', 'Could not start listening: %s'), e && e.name ? e.name : 'error'));
				return false;
			}
		}

		function onEnd() {
			if (st.startedAt) {
				st.listened += env.now() - st.startedAt;
				st.startedAt = 0;
			}
			if (!st.on) {
				return;
			}
			st.stops++;
			st.quickStops = env.now() - st.recStartedAt < QUICK_STOP_MS ? st.quickStops + 1 : 0;
			if (env.isHidden()) {
				log(t('vcLogHiddenEnd', 'The browser stopped listening (page hidden). Not restarted.'));
				stop(t('vcStoppedHidden', 'Stopped: the page was hidden. Tap Start listening again.'));
				return;
			}
			if (st.quickStops >= GIVE_UP_AFTER) {
				log(t('vcLogGaveUp', 'The browser stopped listening 5 times in a row at once. Not restarted.'));
				stop(t('vcKeepsStopping', 'It keeps stopping. Tap Start listening again.'));
				return;
			}
			// Start again after a short pause, a little longer each time it stops at once.
			var wait = 250 + st.quickStops * 750;
			setState('waiting', t('vcRestarting', 'Restarting…'), t('vcRestartingNote', 'The browser stopped listening. Starting again.'));
			changed();
			env.setTimeout(function () {
				if (!st.on || env.isHidden()) {
					return;
				}
				if (startRec()) {
					st.restarts++;
					log(t('vcLogRestarted', 'The browser stopped listening. Restarted.'));
				} else {
					st.failures++;
					log(t('vcLogRestartFailed', 'The browser stopped listening. Restart failed — tap Start listening.'));
					stop(t('vcTapAgain', 'Tap Start listening again.'));
				}
				changed();
			}, wait);
		}

		function onResult(e) {
			var interim = '';
			for (var i = e.resultIndex || 0; i < e.results.length; i++) {
				var r = e.results[i];
				if (!r || !r[0]) {
					continue;
				}
				if (!r.isFinal) {
					interim += r[0].transcript + ' ';
					continue;
				}
				var alts = [];
				for (var a = 0; a < r.length && a < 3; a++) {
					if (r[a] && r[a].transcript) {
						alts.push(r[a].transcript);
					}
				}
				heard(alts);
			}
			if (interim) {
				st.heard = interim.trim();
				st.heardInterim = true;
			}
			changed();
		}

		function isSpeaking() {
			return env.now() < st.speakingUntil || !!(env.synth && env.synth.speaking);
		}

		/* A final sentence, with up to three alternatives. */
		function heard(alts) {
			var text = alts[0] || '';
			st.heard = text;
			st.heardInterim = false;
			var now = env.now();
			if (isSpeaking()) {
				st.selfTests++;
				if (overlap(text, st.lastReadBack)) {
					st.selfHeard++;
					log(fmt(t('vcLogHeardSelf', 'Heard while the phone was talking: "%s" — it heard itself.'), text));
				} else {
					log(fmt(t('vcLogHeardTalking', 'Heard while the phone was talking: "%s"'), text));
				}
				paintSelf();
				changed();
				return; // Never act on what is heard while the phone talks.
			}
			var found = null;
			var list = null;
			for (var i = 0; i < alts.length; i++) {
				var w = tokens(alts[i]);
				var f = findWake(w, st.wake);
				if (f.at !== -1) {
					found = f;
					list = w;
					break;
				}
				if (f.near && !found) {
					found = f;
				}
			}
			if (found && found.at !== -1) {
				st.wakeCount++;
				var rest = list.slice(found.at);
				log(fmt(t('vcLogWake', 'Wake phrase caught in "%s"'), text));
				if (rest.length) {
					act(readCommand(rest));
				} else {
					st.awakeUntil = now + AWAKE_MS;
					showCommand(t('vcAwake', 'Awake: say the command now (8 seconds).'), true);
					st.flash++;
				}
				changed();
				return;
			}
			if (found && found.near) {
				st.nearCount++;
				log(fmt(t('vcLogAlmost', 'Almost the wake phrase, not taken: "%s"'), text));
			}
			if (now < st.awakeUntil) {
				st.awakeUntil = 0;
				act(readCommand(tokens(text)));
			}
			changed();
		}

		function showCommand(text, lit) {
			st.command = text;
			st.commandLit = !!lit;
		}

		/* What the command would do. Practice only: nothing is ever saved or sent. */
		function act(cmd) {
			var now = env.now();
			st.split = null;
			st.splitNote = '';
			if (cmd.kind === 'yes') {
				if (now < st.waitingYesUntil) {
					st.waitingYesUntil = 0;
					showCommand(fmt(t('vcYesHeard', 'YES heard for: %s (practice — nothing saved)'), st.lastReadBack), true);
					st.yesNote = '';
					log(t('vcLogYes', 'Yes heard in time.'));
					speak(t('vcSpokenSaved', 'Saved. Practice only.'));
				} else {
					showCommand(t('vcYesNothing', 'Yes heard, but nothing was waiting for a yes. Ignored.'), false);
					log(t('vcLogYesNothing', 'Yes with nothing waiting. Ignored.'));
				}
				return;
			}
			// Anything else cancels a yes that was waiting.
			st.waitingYesUntil = 0;
			st.yesNote = '';
			if (cmd.kind === 'no') {
				showCommand(t('vcCancelled', 'Cancelled.'), false);
				log(t('vcLogCancelled', 'Cancelled by voice.'));
				speak(t('vcCancelled', 'Cancelled.'));
				return;
			}
			if (cmd.kind === 'undo') {
				showCommand(t('vcUndo', 'Undo heard (practice — nothing to undo).'), false);
				log(t('vcLogUndo', 'Undo heard.'));
				return;
			}
			if (cmd.kind === 'empty') {
				return;
			}
			var back = readBack(cmd);
			st.lastReadBack = back;
			showCommand(back, true);
			if (cmd.split) {
				st.split = { count: cmd.split.count, inches: cmd.split.inches, text: fmt(t('vcSplitChoice', '%1$s fish · %2$s in?'), cmd.split.count, cmd.split.inches) };
				st.splitNote = fmt(t('vcSplitNote', 'Heard "%1$s inch": no fish order uses that size. Did you say %2$s %3$s inch?'), cmd.inches, numberName(cmd.split.count), numberName(cmd.split.inches));
			}
			st.waitingYesUntil = now + YES_MS;
			st.yesNote = fmt(t('vcYesHint', 'To practice: say "%s, yes" within 10 seconds. Anything else cancels.'), wakeName(st.wake));
			log(fmt(t('vcLogCommand', 'Command: %s'), back));
			speak(cmd.split ? fmt(t('vcSpokenSplit', 'Did you mean %1$s fish, %2$s inch?'), cmd.split.count, cmd.split.inches) + ' ' + back : back);
		}

		/* ---- Talking back ---- */
		function speak(text) {
			if (!st.readAloud || !env.synth || !env.Utterance) {
				return;
			}
			try {
				env.synth.cancel();
				var u = new env.Utterance(text.split(' · ').join(', '));
				u.lang = 'en-US';
				// A guess at how long it talks, so what is heard meanwhile is marked; onend moves it on.
				st.speakingUntil = env.now() + 1500 + text.length * 90;
				u.onend = function () { st.speakingUntil = env.now() + 600; };
				env.synth.speak(u);
			} catch (e) {
				log(fmt(t('vcCouldNotTalk', 'Could not talk: %s'), e && e.name ? e.name : 'error'));
			}
		}

		function paintSelf() {
			st.selfText = st.selfTests ? fmt(t('vcSelfCount', 'Heard itself talking: %1$d of %2$d times something was heard while it talked.'), st.selfHeard, st.selfTests) : t('vcSelfNone', 'Heard itself talking: nothing heard while it talked (yet).');
		}

		/* ---- Start / stop ---- */
		function start() {
			if (!env.SR || st.on) {
				return;
			}
			st.on = true;
			st.quickStops = 0;
			setState('waiting', t('vcStarting', 'Starting…'), t('vcAllowMic', 'Allow the microphone if the phone asks.'));
			log(t('vcLogStart', 'Start tapped.'));
			takeLock();
			if (env.synth && env.Utterance && st.readAloud) {
				// Some phones only talk after a tap has started talking once.
				try { env.synth.speak(new env.Utterance(' ')); } catch (e) { /* no voice */ }
			}
			if (!startRec()) {
				stop(t('vcCouldNotStartShort', 'Could not start listening.'));
			}
			changed();
		}

		function stop(note) {
			st.on = false;
			var rec = st.rec;
			st.rec = null;
			if (st.startedAt) {
				st.listened += env.now() - st.startedAt;
				st.startedAt = 0;
			}
			if (rec) {
				try { rec.abort(); } catch (e) { /* already stopped */ }
			}
			dropLock();
			setState('off', t('vcNotListening', 'Not listening'), note || t('vcStopped', 'Stopped.'));
			changed();
		}

		function toggle() {
			if (st.on) {
				log(t('vcLogStop', 'Stop tapped.'));
				stop(t('vcStopped', 'Stopped.'));
			} else {
				start();
			}
		}

		/* The page was hidden (another app, the screen locked): stop at once, never restart by itself. */
		function hidden() {
			if (st.on) {
				log(t('vcLogHidden', 'Page hidden: stopped listening.'));
				stop(t('vcStoppedHidden', 'Stopped: the page was hidden. Tap Start listening again.'));
			}
		}

		function setWake(kind) {
			st.wake = WAKES[kind] ? kind : 'finn';
			log(fmt(t('vcLogWakeNow', 'Wake phrase now: %s'), wakeName(st.wake)));
			if (st.on && st.stateKind === 'listening') {
				st.stateNote = listeningNote();
			}
			changed();
		}

		function setReadAloud(on) {
			st.readAloud = !!on;
			if (st.readAloud && !st.selfTests) {
				st.selfText = t('vcSelfWatch', 'Heard itself talking: say a command and watch this line.');
			}
			changed();
		}

		function setKeepOn(on) {
			st.keepOn = !!on;
			if (!st.on) {
				changed();
				return;
			}
			if (st.keepOn) {
				takeLock();
			} else {
				dropLock();
				st.lockText = t('vcLockOff', 'Kept the screen on: no (the tick is off)');
				st.lockKind = '';
			}
			changed();
		}

		function listenedMs() {
			return st.listened + (st.startedAt ? env.now() - st.startedAt : 0);
		}

		/* What this browser is missing, in plain words ([] = nothing). */
		function missing() {
			var m = [];
			if (!env.SR) { m.push(t('vcMissListen', 'listening (speech recognition)')); }
			if (!env.wakeLock || !env.wakeLock.request) { m.push(t('vcMissLock', 'keeping the screen on (wake lock)')); }
			if (!env.synth) { m.push(t('vcMissTalk', 'talking (speech synthesis)')); }
			if (!env.secure) { m.push(t('vcMissHttps', 'a secure https address')); }
			return m;
		}

		return {
			st: st,
			start: start,
			stop: stop,
			toggle: toggle,
			heard: heard,
			hidden: hidden,
			setWake: setWake,
			setReadAloud: setReadAloud,
			setKeepOn: setKeepOn,
			listenedMs: listenedMs,
			missing: missing
		};
	}

	/* ---------------------------------------------------------------- */
	/*  Plain-word lines the screen and the report share                 */
	/* ---------------------------------------------------------------- */

	function stopsLine(st) {
		var text = fmt(st.stops === 1 ? t('vcStopsOne', 'The browser stopped listening %d time.') : t('vcStops', 'The browser stopped listening %d times.'), st.stops) + ' ' +
			fmt(st.restarts === 1 ? t('vcRestartsOne', 'Restarted %d time.') : t('vcRestarts', 'Restarted %d times.'), st.restarts);
		if (st.failures) {
			text += ' ' + fmt(st.failures === 1 ? t('vcFailsOne', 'Could not restart %d time.') : t('vcFails', 'Could not restart %d times.'), st.failures);
		}
		return text;
	}

	function timeLine(ms) {
		var s = Math.floor(Math.max(0, ms) / 1000);
		return fmt(t('vcTime', 'Listening time: %s'), Math.floor(s / 60) + ':' + (s % 60 < 10 ? '0' : '') + (s % 60));
	}

	function missingLine(m) {
		return m.length ? fmt(t('vcMissing', 'Missing on this browser: %s.'), m.join(', ')) : t('vcNothingMissing', 'Nothing missing: this browser can listen, keep the screen on and talk.');
	}

	/**
	 * The report "Copy this report" puts on the clipboard.
	 *
	 * @param {Object} s       session()'s answer.
	 * @param {Object} browser { agent, standalone }.
	 * @return {string}
	 */
	function report(s, browser) {
		var st = s.st;
		return [
			t('vcReportTitle', 'Voice check report'),
			fmt(t('vcReportBrowser', 'Browser: %s'), browser.agent || ''),
			fmt(t('vcReportHome', 'Opened from the Home Screen: %s'), browser.standalone ? t('vcYes', 'yes') : t('vcNo', 'no')),
			fmt(t('vcReportWake', 'Wake phrase: %s'), wakeName(st.wake)),
			fmt(t('vcReportCaught', 'Caught: %1$d · Almost: %2$d'), st.wakeCount, st.nearCount),
			stopsLine(st),
			st.lockText,
			timeLine(s.listenedMs()),
			st.selfText,
			missingLine(s.missing()),
			'',
			st.log.join('\n')
		].join('\n');
	}

	function clock(ms) {
		var d = new Date(ms);
		var p = function (n) { return (n < 10 ? '0' : '') + n; };
		return p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds());
	}

	/* ---------------------------------------------------------------- */
	/*  The screen (mounted by front-desk.js with its kit)               */
	/* ---------------------------------------------------------------- */

	/**
	 * @param {Object} kit el, t, i18n, cfg, header, bar, button.
	 * @return {{isView: function(string): boolean, render: function(Element)}}
	 */
	api.mount = function (kit) {
		words = kit.i18n || null;
		var el = kit.el;
		var doc = root.document;
		var nav = root.navigator || {};
		var s = null;
		var browser = null;
		var n = {};
		var ticker = null;

		function env() {
			return {
				SR: root.SpeechRecognition || root.webkitSpeechRecognition || null,
				now: function () { return Date.now(); },
				setTimeout: function (fn, ms) { return root.setTimeout(fn, ms); },
				isHidden: function () { return !!doc.hidden; },
				wakeLock: nav.wakeLock && nav.wakeLock.request ? nav.wakeLock : null,
				synth: root.speechSynthesis || null,
				Utterance: root.SpeechSynthesisUtterance || null,
				secure: !!root.isSecureContext,
				clock: clock,
				onChange: paint
			};
		}

		function card(label, children, cls) {
			return el('div', { class: 'fh-fd-vc-card' + (cls ? ' ' + cls : '') }, [label ? el('p', { class: 'fh-fd-vc-label', text: label }) : null].concat(children));
		}

		function paint() {
			if (!s || !n.state) {
				return;
			}
			var st = s.st;
			n.start.textContent = st.on ? t('vcStop', 'Stop listening') : t('vcStart', 'Start listening');
			n.start.className = 'fh-fd-vc-start' + (st.on ? ' is-on' : '');
			n.state.textContent = st.stateText;
			n.state.className = 'fh-fd-vc-state is-' + st.stateKind;
			n.stateNote.textContent = st.stateNote;
			n.heard.textContent = st.heard || '…';
			n.heard.className = 'fh-fd-vc-heard' + (st.heardInterim ? ' is-interim' : '');
			n.wakeCount.textContent = String(st.wakeCount);
			n.nearCount.textContent = String(st.nearCount);
			n.command.textContent = st.command;
			n.command.className = 'fh-fd-vc-command' + (st.commandLit ? ' is-lit' : '') + (st.flash % 2 ? ' is-flash' : '');
			n.choices.textContent = '';
			if (st.split) {
				n.choices.appendChild(el('span', { class: 'fh-fd-vc-choice', text: st.split.text }));
				n.choices.appendChild(el('p', { class: 'fh-fd-vc-muted', text: st.splitNote }));
			}
			n.yesNote.textContent = st.yesNote;
			n.lock.textContent = st.lockText;
			n.lock.className = st.lockKind ? 'is-' + st.lockKind : '';
			n.stops.textContent = stopsLine(st);
			n.time.textContent = timeLine(s.listenedMs());
			n.self.textContent = st.selfText;
			n.self.className = st.selfHeard ? 'is-warn' : '';
			n.log.textContent = '';
			st.log.forEach(function (line) {
				n.log.appendChild(el('li', { text: line }));
			});
		}

		function copy() {
			var text = report(s, { agent: nav.userAgent || '', standalone: !!(root.matchMedia && root.matchMedia('(display-mode: standalone)').matches) || nav.standalone === true });
			var done = function (ok) {
				n.copyNote.textContent = ok ? t('vcCopied', 'Copied. Paste it in a message.') : t('vcNotCopied', 'Could not copy: take a screenshot instead.');
			};
			if (nav.clipboard && nav.clipboard.writeText) {
				nav.clipboard.writeText(text).then(function () { done(true); }, function () { done(false); });
			} else {
				done(false);
			}
		}

		function render(app) {
			if (!s) {
				browser = env();
				s = session(browser);
				// Listen only while the page is in sight: hidden or left = stop at once.
				doc.addEventListener('visibilitychange', function () {
					if (doc.hidden) {
						s.hidden();
					}
				});
				root.addEventListener('pagehide', function () {
					if (s.st.on) {
						s.stop();
					}
				});
			}
			var m = s.missing();
			var cannot = !browser.SR;

			app.appendChild(kit.header(t('vcTitle', 'Voice check'), [
				t('vcIntro', 'Practice only: nothing is saved and nothing goes to the shop. It shows whether this phone can keep listening for a wake phrase in the fish room.'),
				el('br'),
				t('vcPrivacy', 'While it listens, the phone\'s browser sends the sound to its maker\'s speech service — the same as "Say a bag".')
			]));

			var screen = el('div', { class: 'fh-fd-vc' });
			if (cannot) {
				screen.appendChild(card(null, [
					el('p', { class: 'fh-fd-vc-cannot', text: t('vcCannot', 'This browser cannot listen. Try Chrome on Android or Safari on iPhone.') }),
					el('p', { class: 'fh-fd-vc-muted', text: !browser.secure ? t('vcCannotHttps', 'This page also needs an https address.') : t('vcCannotHome', 'On an iPhone, a page added to the Home Screen cannot listen: open it in Safari itself.') })
				], 'is-cannot'));
			}

			var select = el('select', { id: 'fh-fd-vc-wake', class: 'fh-fd-input', 'aria-label': t('vcWakeLabel', 'Wake phrase'), on: { change: function (e) { s.setWake(e.target.value); } } },
				['finn', 'hotel', 'listen'].map(function (k) {
					var o = el('option', { value: k, text: wakeName(k) });
					o.selected = k === s.st.wake;
					return o;
				}));
			function tick(id, label, checked, onChange) {
				return el('label', { class: 'fh-fd-vc-tick', for: id }, [
					el('input', { type: 'checkbox', id: id, checked: checked, on: { change: function (e) { onChange(e.target.checked); } } }),
					' ' + label
				]);
			}
			screen.appendChild(card(t('vcWakeLabel', 'Wake phrase'), [
				select,
				tick('fh-fd-vc-read', t('vcReadAloud', 'Read it back aloud'), s.st.readAloud, s.setReadAloud),
				tick('fh-fd-vc-keep', t('vcKeepOn', 'Keep the screen on'), s.st.keepOn, s.setKeepOn)
			]));

			n.start = el('button', { type: 'button', id: 'fh-fd-vc-start', class: 'fh-fd-vc-start', disabled: cannot, on: { click: function () { s.toggle(); } } });
			screen.appendChild(n.start);

			n.state = el('p', { id: 'fh-fd-vc-state' });
			n.stateNote = el('p', { class: 'fh-fd-vc-muted', id: 'fh-fd-vc-state-note' });
			screen.appendChild(card(t('vcNow', 'Now'), [n.state, n.stateNote]));

			n.heard = el('p', { id: 'fh-fd-vc-heard' });
			screen.appendChild(card(t('vcIHeard', 'I heard'), [n.heard]));

			n.wakeCount = el('p', { class: 'fh-fd-vc-count', id: 'fh-fd-vc-wake-count' });
			n.nearCount = el('p', { class: 'fh-fd-vc-count', id: 'fh-fd-vc-near-count' });
			screen.appendChild(el('div', { class: 'fh-fd-vc-row' }, [
				card(t('vcCaught', 'Wake phrase caught'), [n.wakeCount]),
				card(t('vcAlmost', 'Almost (not taken)'), [n.nearCount])
			]));

			n.command = el('p', { id: 'fh-fd-vc-command' });
			n.choices = el('div', { id: 'fh-fd-vc-choices' });
			n.yesNote = el('p', { class: 'fh-fd-vc-muted', id: 'fh-fd-vc-yes-note' });
			screen.appendChild(card(t('vcUnderstood', 'Command understood'), [n.command, n.choices, n.yesNote]));

			n.lock = el('p', { id: 'fh-fd-vc-lock' });
			n.stops = el('p', { id: 'fh-fd-vc-stops' });
			n.time = el('p', { id: 'fh-fd-vc-time' });
			n.self = el('p', { id: 'fh-fd-vc-self' });
			n.missing = el('p', { class: 'fh-fd-vc-muted', id: 'fh-fd-vc-missing', text: missingLine(m) });
			screen.appendChild(card(t('vcChecks', 'Checks'), [n.lock, n.stops, n.time, n.self, n.missing]));

			n.log = el('ul', { class: 'fh-fd-vc-log', id: 'fh-fd-vc-log' });
			n.copyNote = el('span', { class: 'fh-fd-vc-muted', id: 'fh-fd-vc-copy-note' });
			screen.appendChild(card(t('vcHappened', 'What happened (newest first)'), [
				n.log,
				el('p', { class: 'fh-fd-vc-copy' }, [
					el('button', { type: 'button', id: 'fh-fd-vc-copy', class: 'fh-fd-btn fh-fd-btn--quiet', text: t('vcCopy', 'Copy this report'), on: { click: copy } }),
					' ',
					n.copyNote
				])
			]));
			app.appendChild(screen);

			kit.bar([
				kit.button(t('vcBack', 'Back to the Front Desk'), 'fh-fd-btn--quiet fh-fd-btn--row', function () {
					if (s.st.on) {
						s.stop();
					}
					root.location.href = kit.cfg.baseUrl;
				})
			]);

			if (!ticker) {
				ticker = root.setInterval(function () {
					if (n.time) {
						n.time.textContent = timeLine(s.listenedMs());
					}
				}, 1000);
			}
			paint();
		}

		return {
			isView: function (view) { return view === 'voicecheck'; },
			render: render,
			session: function () { return s; }
		};
	};

	api.tokens = tokens;
	api.findWake = findWake;
	api.readCommand = readCommand;
	api.readBack = readBack;
	api.overlap = overlap;
	api.session = session;
	api.report = report;
	api.stopsLine = stopsLine;
	api.timeLine = timeLine;
	api.missingLine = missingLine;
	api.WAKES = WAKES;
	api.QUICK_STOP_MS = QUICK_STOP_MS;
	api.GIVE_UP_AFTER = GIVE_UP_AFTER;
	api.useWords = function (list) { words = list || null; };

	root.fhVoiceCheck = api;

	if (typeof module !== 'undefined' && module.exports) {
		module.exports = api;
	}
})(typeof window !== 'undefined' ? window : globalThis);
