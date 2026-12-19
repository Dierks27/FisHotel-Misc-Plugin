/**
 * Voice check (0.46.38.1) — js/front-desk-voice.js: the small reader on
 * the owner's sentences (every way a phone writes a size, the lead words,
 * filler words, "6 inch" a size and never 6 fish, "24 inch" asked about
 * as 2 fish · 4 in?, "did not come"), the three wake phrases and the
 * "almost" ones, and the session driven with a faked recogniser and a
 * clock of its own: interim and final results with three alternatives,
 * a wake phrase alone then the command in the next session, restart
 * counting, the give-up after 5 quick stops, the page hidden = stopped
 * and never restarted, "yes" taken only after a read-back and only with
 * the wake phrase, what is heard while the phone talks never acted on,
 * the screen kept on, what the browser is missing, and the report. The
 * wiring: the page opens it only from &voice=1, the picker's link, and
 * the screen's script has no request in it.
 *
 * Run from the plugin root:  node includes/sections/clean-room/tests/front-desk-voice.test.js
 */
'use strict';

var path = require( 'path' );
var fs   = require( 'fs' );
var v    = require( path.join( __dirname, '..', 'js', 'front-desk-voice.js' ) );
var src  = fs.readFileSync( path.join( __dirname, '..', 'js', 'front-desk-voice.js' ), 'utf8' );
var desk = fs.readFileSync( path.join( __dirname, '..', 'js', 'front-desk.js' ), 'utf8' );

var checks   = 0;
var failures = 0;
function check( label, ok, detail ) {
	checks++;
	if ( ok ) {
		console.log( '  ok   ' + label );
	} else {
		failures++;
		console.log( '  FAIL ' + label + ( undefined !== detail ? '\n       ' + JSON.stringify( detail ) : '' ) );
	}
}

function read( text ) {
	var c = v.readCommand( v.tokens( text ) );
	return { c: c, back: v.readBack( c ) };
}
function wake( text, kind ) {
	return v.findWake( v.tokens( text ), kind || 'finn' );
}

var FIREFISH = '2 fish · 4 in · Purple Firefish · Tank 521';
var NASO     = '1 fish · 6 in · Blonde Naso · Tank 511';

console.log( '1. The reader on the owner\'s sentences' );
var r = read( 'Confirmed received 2 4 inch Purple Firefish in tank 521' );
check( '"Confirmed received 2 4 inch Purple Firefish in tank 521" → ' + r.back, FIREFISH === r.back );
r = read( 'Received 2 four inch purple firefish into tank 521' );
check( '"received 2 four inch … into tank 521" → ' + r.back, FIREFISH === r.back );
r = read( 'Confirm 1 six inch blonde naso tank 511' );
check( '"Confirm 1 six inch blonde naso tank 511" → ' + r.back, NASO === r.back );
r = read( 'Check in a 6 inch Blonde naso into Tank 511' );
check( '"Check in a 6 inch Blonde naso into Tank 511" → ' + r.back, NASO === r.back );
r = read( 'confirmed received 2 4" purple firefish in tank 521' );
check( '4" (an inch mark) → ' + r.back, FIREFISH === r.back );
r = read( 'confirmed received 2 4\u2033 purple firefish in tank 521' );
check( '4\u2033 (a curly inch mark) → ' + r.back, FIREFISH === r.back );
[ [ '4 inches', '4 in' ], [ '4 in', '4 in' ], [ '4-inch', '4 in' ], [ '4.5 inch', '4.5 in' ], [ '4 and a half inch', '4.5 in' ], [ '4 1/2 inch', '4.5 in' ] ].forEach( function ( pair ) {
	var got = read( 'received 2 ' + pair[ 0 ] + ' purple firefish in tank 521' ).back;
	check( JSON.stringify( pair[ 0 ] ) + ' → ' + got, '2 fish · ' + pair[ 1 ] + ' · Purple Firefish · Tank 521' === got );
} );
r = read( 'please the confirmed received 2 4 inch purple firefish in the tank 521' );
check( 'filler words ("please", "the") → ' + r.back, FIREFISH === r.back );
r = read( 'confirmed received 24 inch purple firefish in tank 521' );
check( '"24 inch" offers 2 fish · 4 in', r.c.split && 2 === r.c.split.count && 4 === r.c.split.inches, r.c );
r = read( 'confirmed received 6 inch blonde naso in tank 511' );
check( '"6 inch" is a size, never 6 fish (count not said)', 1 === r.c.count && ! r.c.countSaid && 6 === r.c.inches && ! r.c.split && '1 fish (count not said) · 6 in · Blonde Naso · Tank 511' === r.back, r.back );
r = read( 'received 10 inch blonde naso in tank 511' );
check( '"10 inch" (a 0 in it) is not split', ! r.c.split );
r = read( 'received 2 purple firefish' );
check( 'no size, no tank: said so', '2 fish · no size said · Purple Firefish · no tank said' === r.back, r.back );
r = read( 'the purple firefish did not come' );
check( '"… did not come" → ' + r.back, 'Did not come: Purple Firefish' === r.back );
r = read( 'the purple firefish didn\'t come' );
check( '"… didn\'t come" → ' + r.back, 'Did not come: Purple Firefish' === r.back );
check( '"yes", "no", "cancel", "undo" are their own kinds', 'yes' === read( 'yes' ).c.kind && 'no' === read( 'no' ).c.kind && 'no' === read( 'cancel' ).c.kind && 'undo' === read( 'undo' ).c.kind );
check( 'a word in another alphabet never breaks it (no pattern over it)', FIREFISH === read( 'received 2 4 inch purple firefish \u00e9 in tank 521' ).back, read( 'received 2 4 inch purple firefish \u00e9 in tank 521' ).back );

console.log( '2. The three wake phrases, and the "almost" ones' );
check( 'okay Finn', 2 === wake( 'okay Finn confirmed received' ).at );
check( 'OK fin', 2 === wake( 'OK fin received' ).at );
check( 'o.k. finn', 2 === wake( 'o.k. finn' ).at );
var fine = wake( 'okay fine whatever' );
check( '"okay fine" is almost, not the wake phrase', -1 === fine.at && fine.near );
check( '"okay thin" is almost', wake( 'okay thin' ).near && -1 === wake( 'okay thin' ).at );
check( 'ordinary talk does not wake ("the fins look fine okay")', -1 === wake( 'the fins look fine okay' ).at );
check( 'Hey Fish Hotel (three words)', 3 === wake( 'hey fish hotel received', 'hotel' ).at );
check( 'hey fishotel (one word)', 2 === wake( 'hey fishotel', 'hotel' ).at );
check( '"hey fish" alone is almost for Hey Fish Hotel', wake( 'hey fish', 'hotel' ).near && -1 === wake( 'hey fish', 'hotel' ).at );
check( 'Finn, listen', 2 === wake( 'Finn, listen', 'listen' ).at && 2 === wake( 'fin listen', 'listen' ).at );
check( '"Finn lesson" is almost for Finn, listen', wake( 'finn lesson', 'listen' ).near );
check( 'Okay Finn is not Finn, listen', -1 === wake( 'okay finn', 'listen' ).at );

console.log( '3. The session with a faked recogniser' );
function rig( opts ) {
	opts = opts || {};
	var w = { t: 1000000, timers: [], recs: [], hidden: false, spoken: [], locks: 0, changes: 0 };
	function FakeRec() {
		this.started = false;
		w.recs.push( this );
	}
	FakeRec.prototype.start = function () {
		if ( this.started ) {
			throw new Error( 'already' );
		}
		this.started = true;
		if ( this.onstart ) {
			this.onstart( {} );
		}
	};
	FakeRec.prototype.abort = function () {
		this.end();
	};
	FakeRec.prototype.stop = function () {
		this.end();
	};
	FakeRec.prototype.end = function () {
		if ( this.ended ) {
			return;
		}
		this.ended = true;
		if ( this.onend ) {
			this.onend( {} );
		}
	};
	var lockApi = {
		request: function () {
			w.locks++;
			return { then: function ( ok ) { ok( { release: function () { w.letGo = ( w.letGo || 0 ) + 1; }, addEventListener: function () {} } ); } };
		}
	};
	function Utter( text ) {
		this.text = text;
	}
	var env = {
		SR: false === opts.sr ? null : FakeRec,
		now: function () { return w.t; },
		setTimeout: function ( fn, ms ) { w.timers.push( { at: w.t + ms, fn: fn } ); },
		isHidden: function () { return w.hidden; },
		wakeLock: false === opts.lock ? null : lockApi,
		synth: { speaking: false, cancel: function () {}, speak: function ( u ) { w.spoken.push( u.text ); } },
		Utterance: Utter,
		secure: false !== opts.secure,
		clock: function () { return '10:00:00'; },
		onChange: function () { w.changes++; }
	};
	w.s = v.session( env );
	w.rec = function () { return w.recs[ w.recs.length - 1 ]; };
	w.advance = function ( ms ) {
		w.t += ms;
		var due = w.timers.filter( function ( x ) { return x.at <= w.t; } );
		w.timers = w.timers.filter( function ( x ) { return x.at > w.t; } );
		due.forEach( function ( x ) { x.fn(); } );
	};
	w.say = function ( alts, interim ) {
		var res = alts.map( function ( text ) { return { transcript: text, confidence: 0.9 }; } );
		res.isFinal = ! interim;
		w.rec().onresult( { resultIndex: 0, results: [ res ] } );
	};
	return w;
}

var w = rig();
check( 'before Start: Not listening, nothing started', 'Not listening' === w.s.st.stateText && 0 === w.recs.length );
w.s.toggle();
var rec0 = w.recs[ 0 ];
check( 'Start: one recogniser, continuous, interim results, 3 alternatives, en-US', 1 === w.recs.length && true === rec0.continuous && true === rec0.interimResults && 3 === rec0.maxAlternatives && 'en-US' === rec0.lang );
check( 'Start: Listening, and it says the wake phrase to say', 'Listening' === w.s.st.stateText && 'listening' === w.s.st.stateKind && /Say "Okay Finn"/.test( w.s.st.stateNote ), w.s.st );
check( 'Start: the screen kept on (a wake lock asked for once)', 1 === w.locks && 'Kept the screen on: yes' === w.s.st.lockText );

w.say( [ 'okay fin confirmed' ], true );
check( 'interim words show, grey (is-interim)', 'okay fin confirmed' === w.s.st.heard && w.s.st.heardInterim && 0 === w.s.st.wakeCount );
w.say( [ 'okay fine I will do it' ] );
check( '"okay fine": almost 1, caught 0', 0 === w.s.st.wakeCount && 1 === w.s.st.nearCount && ! w.s.st.heardInterim );
w.say( [ 'okay thin confirmed received 2 4 inch purple firefish in tank 521', 'okay Finn confirmed received 2 4 inch purple firefish in tank 521' ] );
check( 'the wake phrase found in the second alternative: caught 1, the first not counted as almost', 1 === w.s.st.wakeCount && 1 === w.s.st.nearCount );
check( 'command understood: ' + w.s.st.command, FIREFISH === w.s.st.command && w.s.st.commandLit );
check( 'it waits for a yes, and says how', /say "Okay Finn, yes" within 10 seconds/.test( w.s.st.yesNote ), w.s.st.yesNote );

// Wake alone, then the command in the next session (Android ends a session after each sentence).
w.say( [ 'okay Finn' ] );
check( 'the wake phrase alone → "Awake: say the command now"', /^Awake/.test( w.s.st.command ) && 2 === w.s.st.wakeCount );
w.advance( 2000 );
w.rec().end();
check( 'the browser stops: Restarting…, a restart waits a moment', 'Restarting…' === w.s.st.stateText && 1 === w.recs.length && 1 === w.s.st.stops );
w.advance( 300 );
check( '…then a new recogniser; the stops line counts 1 stop, 1 restart', 2 === w.recs.length && 'The browser stopped listening 1 time. Restarted 1 time.' === v.stopsLine( w.s.st ) && 'Listening' === w.s.st.stateText, v.stopsLine( w.s.st ) );
w.say( [ 'confirmed received 24 inch purple firefish in tank 521' ] );
check( 'awake: the command without the wake phrase is read; "24 inch" offers 2 fish · 4 in?', w.s.st.split && '2 fish · 4 in?' === w.s.st.split.text && /Did you say two four inch\?/.test( w.s.st.splitNote ), w.s.st.split );
w.say( [ 'okay finn yes' ] );
check( '"Okay Finn, yes" within 10 s: heard (practice — nothing saved)', /^YES heard for: .*practice — nothing saved/.test( w.s.st.command ), w.s.st.command );
w.say( [ 'okay finn yes' ] );
check( 'a second yes: nothing was waiting', /nothing was waiting/.test( w.s.st.command ) );
w.say( [ 'okay finn confirm 1 six inch blonde naso tank 511' ] );
w.say( [ 'yes' ] );
check( 'a bare "yes" without the wake phrase does nothing', NASO === w.s.st.command );
w.advance( 11000 );
w.say( [ 'okay finn yes' ] );
check( 'a yes after 10 s: nothing was waiting', /nothing was waiting/.test( w.s.st.command ) );
w.say( [ 'okay finn received 2 four inch purple firefish into tank 521' ] );
w.say( [ 'okay finn no' ] );
w.say( [ 'okay finn yes' ] );
check( '"Okay Finn, no" cancels: the yes after it is ignored', /nothing was waiting/.test( w.s.st.command ) );
w.s.setWake( 'hotel' );
w.say( [ 'okay finn received 2 four inch purple firefish into tank 521' ] );
check( 'with Hey Fish Hotel chosen, "Okay Finn" is not taken', /nothing was waiting/.test( w.s.st.command ) );
w.say( [ 'hey fish hotel received 2 four inch purple firefish into tank 521' ] );
check( '…"Hey Fish Hotel" is', FIREFISH === w.s.st.command && /say "Hey Fish Hotel, yes"/.test( w.s.st.yesNote ) );
w.s.setWake( 'finn' );

console.log( '4. Read it back aloud, and hearing itself' );
w.s.setReadAloud( true );
check( 'ticked: the line asks to watch it', /say a command and watch this line/.test( w.s.st.selfText ) );
w.say( [ 'okay finn confirm 1 six inch blonde naso tank 511' ] );
check( 'read back aloud: "' + w.spoken[ w.spoken.length - 1 ] + '"', '1 fish, 6 in, Blonde Naso, Tank 511' === w.spoken[ w.spoken.length - 1 ] );
w.say( [ 'one fish six in blonde naso tank 511' ] );
check( 'heard while talking, its own words: counted 1 of 1', 'Heard itself talking: 1 of 1 times something was heard while it talked.' === w.s.st.selfText, w.s.st.selfText );
w.say( [ 'okay finn yes' ] );
check( 'a "yes" heard while it talks is never acted on', NASO === w.s.st.command && 1 === w.s.st.selfHeard && 2 === w.s.st.selfTests );
w.advance( 6000 );
w.say( [ 'okay finn yes' ] );
check( 'once it is quiet, "Okay Finn, yes" in time is heard', /^YES heard/.test( w.s.st.command ), w.s.st.command );
check( 'and "Saved. Practice only." is said', 'Saved. Practice only.' === w.spoken[ w.spoken.length - 1 ] );
w.s.setReadAloud( false );

console.log( '5. Errors, quick stops, the page hidden' );
w.rec().onerror( { error: 'network' } );
check( 'a network error is explained in the list', /no internet: this browser sends the sound to a server/.test( w.s.st.log[ 0 ] ) && w.s.st.on );
w.advance( 2000 ); // The session so far counts as a normal one.
w.rec().end();
w.advance( 250 );
check( 'a stop after a normal session: restarted after a short pause, no quick stop counted', w.s.st.on && 0 === w.s.st.quickStops );
var stopsBefore = w.s.st.stops;
for ( var i = 0; i < 5; i++ ) {
	var n = w.recs.length;
	w.rec().end();
	if ( i < 4 ) {
		w.advance( 250 + ( i + 1 ) * 750 );
		check( 'quick stop ' + ( i + 1 ) + ': restarted, waiting a little longer each time', w.recs.length === n + 1 && w.s.st.on );
	}
}
check( 'the 5th quick stop in a row: it gives up — "It keeps stopping. Tap Start listening again."', ! w.s.st.on && 'Not listening' === w.s.st.stateText && 'It keeps stopping. Tap Start listening again.' === w.s.st.stateNote && stopsBefore + 5 === w.s.st.stops, w.s.st.stateNote );
var recsAfter = w.recs.length;
w.advance( 10000 );
check( '…and does not start again by itself', recsAfter === w.recs.length );
check( 'the screen lock is let go when it stops', w.letGo >= 1 && null === w.s.st.lock );

w.s.toggle();
check( 'Start again: listening', w.s.st.on && 'Listening' === w.s.st.stateText );
w.hidden = true;
w.s.hidden();
check( 'the page hidden: stopped at once, and says so', ! w.s.st.on && /the page was hidden/.test( w.s.st.stateNote ) );
var recsHidden = w.recs.length;
w.advance( 5000 );
check( '…never restarted', recsHidden === w.recs.length );
w.hidden = false;
w.s.toggle();
w.hidden = true;
w.rec().end();
w.advance( 5000 );
check( 'the browser stops while the page is hidden: not restarted', ! w.s.st.on && 'Stopped: the page was hidden. Tap Start listening again.' === w.s.st.stateNote );
w.hidden = false;
w.s.toggle();
w.rec().onerror( { error: 'not-allowed' } );
check( 'the microphone refused: stopped, with what to do', ! w.s.st.on && /allow it in the browser settings/.test( w.s.st.stateNote ), w.s.st.stateNote );

console.log( '6. Listening time, the tick, the report' );
var t2 = rig();
t2.s.toggle();
t2.advance( 65000 );
check( 'listening time 1:05', 'Listening time: 1:05' === v.timeLine( t2.s.listenedMs() ) );
t2.s.toggle();
t2.advance( 30000 );
check( 'stopped: the time stays', 'Listening time: 1:05' === v.timeLine( t2.s.listenedMs() ) );
var t3 = rig();
t3.s.setKeepOn( false );
t3.s.toggle();
check( '"Keep the screen on" unticked: no lock asked for, and said so', 0 === t3.locks && 'Kept the screen on: no (the tick is off)' === t3.s.st.lockText );
t3.say( [ 'okay finn received 2 four inch purple firefish into tank 521' ] );
var rep = v.report( t3.s, { agent: 'TestPhone', standalone: false } );
check( 'the report: title, browser, wake phrase, counts, stops, screen, time, missing, the list', /^Voice check report\nBrowser: TestPhone\nOpened from the Home Screen: no\nWake phrase: Okay Finn\nCaught: 1 · Almost: 0\nThe browser stopped listening 0 times\. Restarted 0 times\.\nKept the screen on: no \(the tick is off\)\nListening time: 0:00\n/.test( rep ) && /Nothing missing/.test( rep ) && /Command: 2 fish · 4 in · Purple Firefish · Tank 521/.test( rep ), rep );

console.log( '7. A browser that cannot listen' );
var none = rig( { sr: false, lock: false, secure: false } );
none.s.toggle();
check( 'no recogniser: Start does nothing', ! none.s.st.on && 0 === none.recs.length );
check( 'what is missing, in plain words', 'Missing on this browser: listening (speech recognition), keeping the screen on (wake lock), a secure https address.' === v.missingLine( none.s.missing() ), v.missingLine( none.s.missing() ) );

console.log( '8. The page\'s words come from the server' );
v.useWords( { vcFish: '%s pez', vcTank: 'Tanque %s' } );
check( 'a word handed in is used (t())', '2 pez · 4 in · Purple Firefish · Tanque 521' === read( 'received 2 4 inch purple firefish in tank 521' ).back );
v.useWords( null );

console.log( '9. The wiring' );
check( 'front-desk.js opens it only from the "voice" view, as its own view (the Mic screen keeps "voice")', /cfg\.view === 'voice' && root\.fhVoiceCheck \? 'voicecheck'/.test( desk ) && /case 'voice': renderVoice\(\); break;/.test( desk ) );
check( 'the tank picker has the link "Voice check (practice)" to &voice=1', /el\('a', \{ href: cfg\.baseUrl \+ '&voice=1', text: t\('voiceCheckLink', 'Voice check \(practice\)'\) \}\)/.test( desk ) );
check( 'the screen is drawn before the tables check (practice needs none)', desk.indexOf( 'voiceUi.render(app)' ) < desk.indexOf( 'if (!state.screen.tablesOk)' ) );
check( 'its script has no request in it (no fetch, XMLHttpRequest, sendBeacon, post, ajaxUrl)', ! /fetch\(|XMLHttpRequest|sendBeacon|\.post\(|ajaxUrl|nonce/.test( src ) );
check( 'no pattern in it names a letter outside ASCII', ! /\/[^\n\/]*\\u[0-9a-fA-F]{4}[^\n\/]*\/[gimsuy]*[,.)]/.test( src ) );
check( 'it stops listening when the page is hidden or left', /visibilitychange[\s\S]*s\.hidden\(\)/.test( src ) && /pagehide/.test( src ) );

console.log( '\n' + ( checks - failures ) + ' of ' + checks + ' checks passed' );
process.exit( failures ? 1 : 0 );
