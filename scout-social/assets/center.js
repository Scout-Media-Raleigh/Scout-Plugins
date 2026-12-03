/* Social center page (scout-social). A small dashboard for the client: what needs them first,
   then their posts, plans, requests and photos, each a click away (Joy, 2026-12-03: "make it
   more dashboard-y... make it click through able, just make it clear what they need to do"),
   with a calendar by week, by month or one by one, and the month's report on it (Joy, 2026-12-03).
   On a phone it stacks; on a laptop a sidebar holds the parts, like a dashboard (Joy, 2026-12-03:
   "a mobile version since it stacks well... with a sidebar").
   Each client's page lives on Scout's site at /social/<client>/; their people sign in with the
   link plus a code we email them (Joy, 2026-12-03: "lets do the link plus emailed code").
   Draws only from the data the server sends after the sign-in cookie checks out. */
(function () {
	'use strict';

	var root = document.getElementById('ez');
	var app = document.getElementById('ez-app');
	var side = document.getElementById('ez-sb');
	var D = null;
	var T = { keep: {}, open: {}, picked: [], people: '', ok: '', forKey: '', nudge: {}, toobig: false, need: false, cal: null };
	var toast = null;
	var busy = false;
	var sending = null;
	var stack = ['home'];
	var hist = true;
	/* Signing in: which step, the email they typed, a message, when the last code went out. */
	var S = { step: 'email', email: '', err: '', sentAt: 0, help: null, scout: false };
	var AUTH = ['code', 'verify', 'signout'];

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }

	/* ---------- Talking to the site ---------- */

	function api(body) {
		busy = true;
		root.setAttribute('aria-busy', 'true');
		return fetch(window.location.pathname, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-Scout-Social': '1' },
			body: JSON.stringify(body)
		}).then(function (r) { return r.json(); }).catch(function () {
			return { ok: false, error: 'network' };
		}).then(function (res) {
			busy = false;
			root.removeAttribute('aria-busy');
			if (res && res.signin && AUTH.indexOf(body.do) < 0) { signin(res); return null; }
			if (res && res.ok && res.queue) { D = res; }
			return res;
		});
	}

	/** One file per request, with progress, so a big video gets its own upload. */
	function upload(file, progress) {
		return new Promise(function (resolve) {
			var x = new XMLHttpRequest();
			var f = new FormData();
			f.append('file', file, file.name || 'photo');
			x.open('POST', window.location.pathname);
			x.setRequestHeader('X-Scout-Social', '1');
			x.withCredentials = true;
			x.upload.onprogress = function (e) { if (e.lengthComputable) { progress(e.loaded); } };
			x.onload = function () {
				var res = null;
				try { res = JSON.parse(x.responseText); } catch (err) { res = null; }
				if (x.status === 413) { res = { ok: false, error: 'big' }; }
				resolve(res || { ok: false, error: 'network' });
			};
			x.onerror = function () { resolve({ ok: false, error: 'network' }); };
			x.send(f);
		});
	}

	/* ---------- Pieces every screen uses ---------- */

	function helpWords() {
		var h = (D && D.help) || {};
		return h.phone ? 'Stuck? Call or text us at <a href="tel:' + esc(h.tel) + '">' + esc(h.phone) + '</a>' : 'Stuck? Call or text the person who sent you this link.';
	}
	function help() { return '<p class="ez-help">' + helpWords() + '</p>'; }
	/** Who is signed in, with Sign out: every answer is logged under this person. */
	function whoLine(cls) {
		if (!D || D.preview || !D.meFull) { return ''; }
		return '<p class="' + cls + '">Signed in as ' + esc(D.meFull) + (D.meEmail ? ' (' + esc(D.meEmail) + ')' : '') + '. <button type="button" class="ez-link ez-inline" data-signin="out">Sign out</button></p>';
	}

	/* Scout's look: the bolt (only where the site shows Scout's name) and a small label over each title */
	function bolt() { return D && D.scout ? '<i class="ez-bolt" aria-hidden="true"></i>' : ''; }
	function eb(text) { return '<p class="ez-eyebrow">' + esc(text) + '</p>'; }

	function head() {
		var b = D.brand || {};
		var logo = b.logo ? '<img class="ez-logo" src="' + esc(b.logo) + '" alt="' + esc(b.name) + '">' : '<p class="ez-brand">' + esc(b.name) + '</p>';
		return '<header class="ez-head">' + logo + '<span class="ez-made">' + bolt() + 'Social center</span></header>' +
			(D.preview ? '<p class="ez-preview">You’re previewing this page as Scout. Your answers show in To do and send no email.' + (D.linksOn ? '' : ' Sign-in is off, so only Scout can open it.') + '</p>' : '');
	}

	function back(extra) {
		return '<div class="ez-bar"><button type="button" class="ez-back" data-back="1"><span aria-hidden="true">‹</span> Back</button>' + (extra || '') + '</div>';
	}

	function showToast() {
		if (!toast) { return ''; }
		var t = toast;
		toast = null;
		return '<div class="ez-toast" role="status"><span class="ez-tick" aria-hidden="true">' + (t.plain ? '✗' : '✓') + '</span><p>' + esc(t.text) + '</p>' +
			(t.undo ? '<button type="button" class="ez-link" data-undo="' + esc(t.undo) + '">Undo</button>' : '') + '</div>';
	}

	function thumb(src, label, video) {
		if (src) { return '<span class="ez-thumb"><img src="' + esc(src) + '" alt="" loading="lazy"></span>'; }
		return '<span class="ez-thumb ez-thumb-text">' + esc(label || (video ? 'Video' : 'Words only')) + '</span>';
	}

	function media(list, tall) {
		if (!list || !list.length) { return ''; }
		return '<div class="ez-media' + (tall ? ' is-tall' : '') + '">' + list.map(function (m, i) {
			var alt = list.length > 1 ? 'Picture ' + (i + 1) + ' of ' + list.length : 'The picture for this post';
			return m.type === 'video'
				? '<video src="' + esc(m.url) + '" controls playsinline preload="metadata" aria-label="' + esc(alt) + '"></video>'
				: '<img src="' + esc(m.url) + '" alt="' + esc(alt) + '">';
		}).join('') + '</div>';
	}

	function chip(state, who) {
		var w = who ? esc(who) + ' said yes' : 'You said yes';
		var map = {
			waiting: ['is-need', '', 'Needs you'],
			yes: ['is-good', '✓', w],
			change: ['is-warn', '', 'We’re changing it'],
			skip: ['is-off', '✗', 'Not posting'],
			moved: ['is-off', '', 'Moving to a new day'],
			planning: ['is-off', '', 'Still planning'],
			idea: ['is-idea', '', 'Planned idea'],
			photo: ['is-need', '', 'Needs a photo']
		};
		var c = map[state] || map.waiting;
		return '<span class="ez-chip ' + c[0] + '">' + (c[1] ? '<span aria-hidden="true">' + c[1] + '</span> ' : '') + c[2] + '</span>';
	}

	/* ---------- What needs them ---------- */

	function needs() { return (D && D.queue) || []; }
	function find(key) {
		var all = needs().concat(D.coming.posts, D.coming.plans), i;
		for (i = 0; i < all.length; i++) { if (all[i].key === key) { return all[i]; } }
		return null;
	}
	function waitingKey(key) { return needs().some(function (q) { return q.key === key; }); }
	function nextKey(after) {
		var q = needs(), i;
		for (i = 0; i < q.length; i++) { if (q[i].key === after) { return q[i + 1] ? q[i + 1].key : (q[0] && q[0].key !== after ? q[0].key : ''); } }
		return q[0] ? q[0].key : '';
	}

	function rowText(q) {
		if (q.kind === 'post') {
			return { b: q.name, s: (q.updated ? 'We changed it since you saw it. ' : '') + (q.past ? 'Was set for ' : 'Goes out ') + q.when, img: (q.media[0] && q.media[0].type === 'image') ? q.media[0].url : '', label: q.media[0] ? 'Video' : 'Words only' };
		}
		if (q.kind === 'plan') {
			var pic = q.items.filter(function (r) { return r.img; })[0];
			return { b: q.month + ' plan', s: (q.updated ? 'We changed it since you saw it. ' : '') + plural(q.items.length, 'post', 'posts') + ' to look over', img: pic ? pic.img : '', label: 'Plan' };
		}
		return { b: 'Send us a photo', s: q.what.charAt(0).toUpperCase() + q.what.slice(1) + ', for ' + q.when, img: '', label: 'Photo needed' };
	}

	function needRow(q) {
		var t = rowText(q);
		return '<li><button type="button" class="ez-row" data-go="item:' + esc(q.key) + '">' + thumb(t.img, t.label) +
			'<span class="ez-row-text"><b>' + esc(t.b) + '</b><span>' + esc(t.s) + '</span></span><span class="ez-row-go">' + (q.kind === 'need' ? 'Send' : 'Look') + ' <span aria-hidden="true">›</span></span></button></li>';
	}

	/* ---------- Screens ---------- */

	function home() {
		var q = needs();
		var mins = Math.max(1, Math.round(q.length * 0.6));
		var c = D.coming;
		var lead, first;
		var mark = D.scout ? '<span class="ez-hero-bolt" aria-hidden="true"></span>' : '';
		var day = eb(says(D.today, { weekday: 'long', month: 'long', day: 'numeric' }));
		if (q.length) {
			lead = '<div class="ez-hero">' + mark + day + '<h1 tabindex="-1">Hi ' + esc(D.me) + '.</h1><p class="ez-lead">' + plural(q.length, 'thing needs', 'things need') + ' you. It takes about ' + plural(mins, 'minute', 'minutes') + '.</p>' +
				'<button type="button" class="ez-btn ez-invert" data-go="item:' + esc(q[0].key) + '">Start with the first one</button></div>';
			first = '<section class="ez-card" aria-labelledby="ez-needs"><div class="ez-card-top"><h2 id="ez-needs">Needs you</h2><span class="ez-tally">' + plural(q.length, 'thing', 'things') + '</span></div><ul class="ez-rows">' + q.map(needRow).join('') + '</ul></section>';
		} else {
			lead = '<div class="ez-hero is-clear">' + mark + day + '<h1 tabindex="-1">Hi ' + esc(D.me) + '.</h1><p class="ez-lead"><span class="ez-tick" aria-hidden="true">✓</span> You’re all set. Nothing needs you right now.</p></div>';
			first = '';
		}
		var plansLine = c.plans.length ? c.plans.map(function (p) {
			return p.month + (p.state === 'waiting' ? ' needs you' : p.state === 'yes' ? ' is set' : p.state === 'change' ? ': we’re changing it' : ': we’re still making it');
		}).join('. ') + '.' : 'Your next plan shows here when it’s ready.';
		var open = c.asked.filter(function (a) { return !a.done; }).length;
		var tiles = [
			['plans', 'Your plans', plansLine],
			['ask', 'Ask us for a post', open ? plural(open, 'thing', 'things') + ' you asked for. See where each one stands.' : 'Tell us what to post about.'],
			['photos', 'Send us photos', c.sent ? 'You’ve sent us ' + plural(c.sent, 'photo or video', 'photos and videos') + '. Thank you.' : 'Originals from your phone are best.']
		];
		return head() + showToast() + lead +
			'<div class="ez-dash"><div class="ez-main">' + first + calendar() + '</div><div class="ez-side">' + reportCard() +
			'<div class="ez-tiles">' + tiles.map(function (t) {
				return '<button type="button" class="ez-tile" data-go="' + t[0] + '"><span class="ez-tile-text"><b>' + esc(t[1]) + '</b><span>' + esc(t[2]) + '</span></span><span class="ez-row-go" aria-hidden="true">›</span></button>';
			}).join('') + '</div></div></div>' + help() + whoLine('ez-help ez-who');
	}

	/* ---------- Calendar: by week, by month, or one by one ---------- */

	var VIEWS = [['week', 'Week'], ['month', 'Month'], ['list', 'One by one']];

	function remember(k, v) {
		try {
			if (v === undefined) { return window.localStorage.getItem(k); }
			window.localStorage.setItem(k, v);
		} catch (e) { return null; }
		return null;
	}

	// Dates travel as "2026-12-04" and are worked out in UTC, so no time zone or clock change moves a day.
	function dayOf(s) { var p = s.split('-'); return new Date(Date.UTC(+p[0], +p[1] - 1, +p[2])); }
	function ymd(d) { return d.toISOString().slice(0, 10); }
	function addDays(s, n) { var d = dayOf(s); d.setUTCDate(d.getUTCDate() + n); return ymd(d); }
	function monthOf(s) { return s.slice(0, 8) + '01'; }
	function addMonths(s, n) { var d = dayOf(monthOf(s)); d.setUTCMonth(d.getUTCMonth() + n); return ymd(d); }
	function weekOf(s) { return addDays(s, -((dayOf(s).getUTCDay() - (D.weekStart || 0) + 7) % 7)); }
	function says(s, o) { o.timeZone = 'UTC'; return dayOf(s).toLocaleDateString('en-US', o); }
	function longDay(s) { return says(s, { weekday: 'long', month: 'long', day: 'numeric' }); }

	/** Every post, and every planned idea on a day with no post yet, in date order. */
	function events() {
		var out = [], taken = {};
		D.coming.posts.forEach(function (p) {
			taken[p.date] = true;
			out.push({ date: p.date, kind: 'post', state: p.state, who: p.who, b: p.name, s: p.time, short: p.name.split(' ')[0], img: p.img, video: p.video, go: 'item:' + p.key });
		});
		D.coming.plans.forEach(function (pl) {
			(pl.items || []).forEach(function (r) {
				if (taken[r.date]) { return; }
				var nk = 'need-' + pl.key.slice(5) + '-' + r.key;
				var photo = waitingKey(nk);
				out.push({ date: r.date, kind: 'idea', state: photo ? 'photo' : 'idea', b: r.what, s: r.net ? r.net + ' idea' : 'Idea for a post', short: 'Idea', img: r.img, label: r.card, go: 'item:' + (photo ? nk : pl.key) });
			});
		});
		return out.sort(function (a, b) { return a.date < b.date ? -1 : a.date > b.date ? 1 : 0; });
	}
	function on(all, d) { return all.filter(function (e) { return e.date === d; }); }

	function evRow(e) {
		return '<li><button type="button" class="ez-row" data-go="' + esc(e.go) + '">' + thumb(e.img, e.label || '', e.video) +
			'<span class="ez-row-text"><b>' + esc(e.b) + '</b>' + (e.s ? '<span>' + esc(e.s) + '</span>' : '') + chip(e.state, e.who) + '</span><span class="ez-row-go"><span aria-hidden="true">›</span></span></button></li>';
	}

	var MARK = { waiting: 'need', photo: 'need', yes: 'good', change: 'warn', skip: 'off', moved: 'off', idea: 'idea', planning: 'idea' };
	function pip(e) { return '<span class="ez-pip is-' + (MARK[e.state] || 'idea') + '"><i aria-hidden="true"></i><em>' + esc(e.short) + '</em></span>'; }

	function dayWords(list) {
		var need = list.filter(function (e) { return MARK[e.state] === 'need'; }).length;
		var posts = list.filter(function (e) { return e.kind === 'post'; }).length;
		var ideas = list.length - posts;
		return [posts ? plural(posts, 'post', 'posts') : '', ideas ? plural(ideas, 'idea', 'ideas') : '', need ? need + ' need' + (need === 1 ? 's' : '') + ' you' : ''].filter(Boolean).join(', ') || 'nothing planned';
	}

	function monthView(all) {
		var m = monthOf(T.cal.at), d = weekOf(m), names = '', cells = '', i, list, n;
		for (i = 0; i < 7; i++) { names += '<span>' + says(addDays(d, i), { weekday: 'short' }) + '</span>'; }
		do {
			for (i = 0; i < 7; i++) {
				if (d.slice(0, 7) !== m.slice(0, 7)) {
					cells += '<span class="ez-cell is-out" aria-hidden="true"></span>';
				} else {
					list = on(all, d);
					n = list.length;
					cells += '<button type="button" class="ez-cell' + (d === D.today ? ' is-today' : '') + (d === T.cal.pick ? ' is-picked' : '') + '" data-pick="' + d + '" aria-pressed="' + (d === T.cal.pick) + '" aria-label="' + esc(longDay(d) + (d === D.today ? ', today' : '') + ': ' + dayWords(list)) + '">' +
						'<span class="ez-num">' + dayOf(d).getUTCDate() + '</span>' + (n ? '<span class="ez-pips">' + list.slice(0, n > 3 ? 2 : 3).map(pip).join('') + (n > 3 ? '<span class="ez-more">+' + (n - 2) + '</span>' : '') + '</span>' : '') + '</button>';
				}
				d = addDays(d, 1);
			}
		} while (d.slice(0, 7) === m.slice(0, 7));
		var picked = on(all, T.cal.pick);
		var legend = [['need', 'Needs you'], ['good', 'You said yes'], ['warn', 'We’re changing it'], ['off', 'Not posting'], ['idea', 'Planned idea']];
		return '<div class="ez-month"><div class="ez-wk" aria-hidden="true">' + names + '</div><div class="ez-grid">' + cells + '</div></div>' +
			'<ul class="ez-legend" aria-label="What the marks mean">' + legend.map(function (l) { return '<li><span class="ez-pip is-' + l[0] + '"><i aria-hidden="true"></i></span>' + l[1] + '</li>'; }).join('') + '</ul>' +
			'<div class="ez-picked"><h3>' + esc(longDay(T.cal.pick)) + (T.cal.pick === D.today ? ' <span class="ez-soft">(today)</span>' : '') + '</h3>' +
			(picked.length ? '<ul class="ez-rows">' + picked.map(evRow).join('') + '</ul>' : '<p class="ez-soft">Nothing planned this day. Choose a day with marks to see what’s on it.</p>') + '</div>';
	}

	function weekView(all) {
		var s = weekOf(T.cal.at), out = '', i, d, list;
		for (i = 0; i < 7; i++) {
			d = addDays(s, i);
			list = on(all, d);
			out += '<li class="ez-day' + (d === D.today ? ' is-today' : '') + '"><p class="ez-day-name"><span>' + says(d, { weekday: 'short' }) + '</span><b>' + dayOf(d).getUTCDate() + '</b>' + (d === D.today ? '<em>Today</em>' : '') + '</p>' +
				(list.length ? '<ul class="ez-rows">' + list.map(evRow).join('') + '</ul>' : '<p class="ez-soft ez-none">Nothing planned</p>') + '</li>';
		}
		return '<ol class="ez-week">' + out + '</ol>';
	}

	function listView(all) {
		var up = all.filter(function (e) { return e.date >= D.today; });
		if (!up.length) { return '<p class="ez-soft">Nothing planned yet. Your posts show here when they’re ready.</p>'; }
		var out = '', last = '';
		up.forEach(function (e) {
			if (e.date !== last) {
				out += (last ? '</ul>' : '') + '<h3 class="ez-date">' + esc(longDay(e.date)) + (e.date === D.today ? ' <span class="ez-soft">(today)</span>' : '') + '</h3><ul class="ez-rows">';
				last = e.date;
			}
			out += evRow(e);
		});
		return '<div class="ez-list">' + out + '</ul></div>';
	}

	/** The first and last day the calendar can move to: what's on the page, and never before 30 days ago. */
	function bounds(all) {
		var lo = addDays(D.today, -30), hi = addDays(D.today, 60);
		if (all.length && all[0].date < lo) { lo = all[0].date; }
		if (all.length && all[all.length - 1].date > hi) { hi = all[all.length - 1].date; }
		return { lo: lo, hi: hi };
	}

	function calSetup() {
		if (T.cal) { return; }
		var v = remember('scout_social_view');
		T.cal = { view: /^(week|month|list)$/.test(v || '') ? v : (window.innerWidth < 600 ? 'week' : 'month'), at: D.today, pick: D.today };
	}

	function calendar(full) {
		calSetup();
		var all = events();
		var v = T.cal.view;
		var seg = '<div class="ez-seg" role="group" aria-label="Show the calendar">' + VIEWS.map(function (x) {
			return '<button type="button" class="ez-seg-btn' + (v === x[0] ? ' is-on' : '') + '" aria-pressed="' + (v === x[0]) + '" data-view="' + x[0] + '">' + x[1] + '</button>';
		}).join('') + '</div>';
		var nav = '';
		if (v !== 'list') {
			var b = bounds(all);
			var start = v === 'month' ? monthOf(T.cal.at) : weekOf(T.cal.at);
			var end = v === 'month' ? addDays(addMonths(start, 1), -1) : addDays(start, 6);
			var now = v === 'month' ? monthOf(D.today) === start : weekOf(D.today) === start;
			var same = start.slice(0, 7) === end.slice(0, 7);
			var label = v === 'month' ? says(start, { month: 'long', year: 'numeric' }) : says(start, { month: 'short', day: 'numeric' }) + ' to ' + (same ? dayOf(end).getUTCDate() : says(end, { month: 'short', day: 'numeric' }));
			var unit = v === 'month' ? 'month' : 'week';
			nav = '<div class="ez-cal-nav"><button type="button" class="ez-nav-btn" data-cal="-1" aria-label="Earlier ' + unit + '"' + (start > b.lo ? '' : ' disabled') + '><span aria-hidden="true">‹</span></button>' +
				'<p class="ez-cal-label" aria-live="polite">' + esc(label) + '</p>' +
				'<button type="button" class="ez-nav-btn" data-cal="1" aria-label="Later ' + unit + '"' + (end < b.hi ? '' : ' disabled') + '><span aria-hidden="true">›</span></button>' +
				(now ? '' : '<button type="button" class="ez-link" data-cal="0">Back to this ' + unit + '</button>') + '</div>';
		}
		return '<section class="ez-card ez-cal' + (full ? ' is-full' : '') + '" aria-labelledby="ez-cal-h"><div class="ez-card-top"><h2 id="ez-cal-h"' + (full ? ' class="ez-sr"' : '') + '>Your calendar</h2>' + seg + '</div>' + nav +
			(v === 'month' ? monthView(all) : v === 'week' ? weekView(all) : listView(all)) + '</section>';
	}

	/** Redraw only the calendar, and keep focus on the button that was pressed. */
	function calDraw(sel) {
		var sec = root.querySelector('.ez-cal');
		if (!sec) { draw(); return; }
		sec.outerHTML = calendar(cur() === 'calendar');
		var el = root.querySelector(sel);
		if (!el || el.disabled) { el = root.querySelector('.ez-cal [data-cal]:not([disabled])') || root.querySelector('.ez-cal .ez-seg-btn.is-on'); }
		if (el) { el.focus({ preventScroll: true }); }
	}

	function calMove(n) {
		var v = T.cal.view;
		if (n === 0) { T.cal.at = D.today; T.cal.pick = D.today; return; }
		if (v === 'week') { T.cal.at = addDays(weekOf(T.cal.at), 7 * n); return; }
		T.cal.at = addMonths(T.cal.at, n);
		var m = T.cal.at.slice(0, 7);
		var hit = events().filter(function (e) { return e.date.slice(0, 7) === m; })[0];
		T.cal.pick = D.today.slice(0, 7) === m ? D.today : hit ? hit.date : T.cal.at;
	}

	/** The calendar on its own screen, opened from the sidebar on a laptop. */
	function calScreen() {
		return back() + showToast() + eb('Calendar') + '<h1 tabindex="-1">Your calendar</h1><p class="ez-lead">Every post we’ve made for you, and the ideas we plan to make. Choose a day to see what’s on it, then open any post.</p>' +
			calendar(true) + help();
	}

	/* ---------- How their posts did ---------- */

	function chg(n) {
		return n.change ? '<span class="ez-chg is-' + esc(n.dir || 'same') + '"><i aria-hidden="true"></i>' + esc(n.change) + '</span>' : '';
	}

	function stat(n, more) {
		return '<li class="ez-stat"><span class="ez-stat-l">' + esc(n.label) + '</span><b class="ez-stat-n">' + esc(n.value) + '</b>' + chg(n) + (more ? '<span class="ez-soft ez-small">' + esc(n.about) + '</span>' : '') + '</li>';
	}

	/* Each network keeps its own color from Scout's data set wherever it shows, always beside its name */
	var NETDOT = { Facebook: 1, Google: 2, Instagram: 3, LinkedIn: 5 };
	function dot(name) { return '<i class="ez-dot' + (NETDOT[name] ? ' is-d' + NETDOT[name] : '') + '" aria-hidden="true"></i>'; }

	var FIRST = ['views', 'engagement', 'followers', 'actions', 'reach', 'clicks', 'posts'];

	function reportCard() {
		var r = (D.reports || [])[0];
		if (!r) {
			return '<section class="ez-card ez-rep" aria-labelledby="ez-rep-h">' + eb('Monthly report') + '<h2 id="ez-rep-h">How your posts are doing</h2><p class="ez-soft">Your first monthly report shows here after your first full month of posts.</p></section>';
		}
		var top = r.numbers.slice().sort(function (a, b) { return FIRST.indexOf(a.key) - FIRST.indexOf(b.key); }).slice(0, 3);
		return '<section class="ez-card ez-rep" aria-labelledby="ez-rep-h">' + eb('Monthly report') + '<h2 id="ez-rep-h">How your posts did in ' + esc(r.month) + '</h2>' +
			'<ul class="ez-stats">' + top.map(function (n) { return stat(n, false); }).join('') + '</ul>' +
			'<button type="button" class="ez-btn ez-other" data-go="report:' + esc(r.ym) + '">See the full report</button></section>';
	}

	function report(ym) {
		var list = D.reports || [];
		var i = Math.max(0, list.map(function (r) { return r.ym; }).indexOf(ym));
		var r = list[i];
		if (!r) {
			return back() + eb('Monthly report') + '<h1 tabindex="-1">How your posts are doing</h1><div class="ez-card"><p>Your first monthly report shows here after your first full month of posts.</p></div>' + help();
		}
		var older = list[i + 1], newer = list[i - 1];
		var swap = older || newer ? '<div class="ez-cal-nav">' +
			(older ? '<button type="button" class="ez-back" data-swap="report:' + esc(older.ym) + '"><span aria-hidden="true">‹</span> ' + esc(older.month) + '</button>' : '') +
			(newer ? '<button type="button" class="ez-back ez-later" data-swap="report:' + esc(newer.ym) + '">' + esc(newer.month) + ' <span aria-hidden="true">›</span></button>' : '') + '</div>' : '';
		return back() + showToast() + eb('Monthly report') + '<h1 tabindex="-1">How your posts did in ' + esc(r.month) + '</h1>' + swap +
			(r.note ? '<div class="ez-words ez-note"><b>' + bolt() + (D.scout ? 'A note from Scout' : 'Our note') + '</b><p>' + esc(r.note) + '</p></div>' : '') +
			'<section class="ez-card" aria-labelledby="ez-nums"><h2 id="ez-nums">The month in numbers</h2><ul class="ez-stats is-full">' + r.numbers.map(function (n) { return stat(n, true); }).join('') + '</ul></section>' +
			(r.networks.length ? '<section class="ez-card" aria-labelledby="ez-nets"><h2 id="ez-nets">By network</h2><ul class="ez-rows ez-nets">' + r.networks.map(function (n) {
				return '<li><b>' + dot(n.name) + esc(n.name) + '</b><ul>' + n.numbers.map(function (x) {
					return '<li><span class="ez-net-v">' + esc(x.value) + '</span> ' + esc(x.after) + chg(x) + '</li>';
				}).join('') + '</ul></li>';
			}).join('') + '</ul></section>' : '') +
			(r.top.length ? '<section class="ez-card" aria-labelledby="ez-top"><h2 id="ez-top">Your top posts</h2><ol class="ez-rows ez-top">' + r.top.map(function (t, k) {
				return '<li><div class="ez-row is-static' + (t.img ? '' : ' no-pic') + '"><span class="ez-rank" aria-hidden="true">' + (k < 9 ? '0' : '') + (k + 1) + '</span>' + (t.img ? thumb(t.img, '') : '') + '<span class="ez-row-text"><b>' + (t.net ? dot(t.net) : '') + esc([t.net, t.day].filter(Boolean).join(', ')) + '</b>' +
					'<span>' + (t.words ? '“' + esc(t.words) + '”' : 'A post with no words') + '</span>' +
					'<span class="ez-top-nums">' + t.numbers.map(function (x) { return '<span>' + esc(x.value + ' ' + x.after) + '</span>'; }).join('') + '</span>' +
					(t.link ? '<a class="ez-out" href="' + esc(t.link) + '" target="_blank" rel="noopener">See it on ' + esc(t.net || 'the network') + '</a>' : '') + '</span></div></li>';
			}).join('') + '</ol></section>' : '') +
			'<p class="ez-soft ez-small ez-source">These numbers come from each network’s own counts, so they can differ a little from what you see in the apps.</p>' + help();
	}

	function plans() {
		var list = D.coming.plans;
		return back() + showToast() + eb('Plans') + '<h1 tabindex="-1">Your plans</h1><p class="ez-lead">What we plan to post each month. Saying yes to a plan says yes to the ideas. You still see each post before it goes out.</p>' +
			(list.length ? list.map(function (p) {
				return '<section class="ez-card"><div class="ez-card-top"><h2>' + esc(p.month) + '</h2>' + chip(p.state) + '</div>' +
					(p.state === 'planning' ? '<p>We’re still making it.' + (p.note ? ' ' + esc(p.note) : '') + '</p>' : '<p>' + esc(p.goal) + '</p><p class="ez-soft">' + plural(p.items.length, 'planned post', 'planned posts') + '.</p>' +
					'<button type="button" class="ez-btn ' + (p.state === 'waiting' ? 'ez-go' : 'ez-other') + '" data-go="item:' + esc(p.key) + '">' + (p.state === 'waiting' ? 'Look it over' : 'See the plan') + '</button>') + '</section>';
			}).join('') : '<div class="ez-card"><p>Your next plan shows here when it’s ready.</p></div>') + help();
	}

	function box(key, label, hint, optional) {
		var nudge = T.need === key;
		return '<div class="ez-field"><label for="box-' + esc(key) + '">' + esc(label) + (optional ? ' <span class="ez-soft">(you can skip this)</span>' : '') + '</label>' +
			(hint ? '<p class="ez-soft">' + hint + '</p>' : '') +
			'<textarea class="ez-box" id="box-' + esc(key) + '" data-keep="' + esc(key) + '">' + esc(T.keep[key] || '') + '</textarea>' +
			'<p class="ez-hint">Tip: tap the microphone on your keyboard to talk instead of type.</p>' +
			(nudge ? '<p class="ez-nudge" role="alert">Please write a few words first, then press Send.</p>' : '') + '</div>';
	}

	function itemBar(key) {
		var q = needs();
		var i = q.map(function (x) { return x.key; }).indexOf(key);
		if (i < 0) { return back(); }
		var next = nextKey(key);
		return back('<span class="ez-count">' + (i + 1) + ' of ' + q.length + '</span>' + (next && next !== key ? '<button type="button" class="ez-skip" data-go="item:' + esc(next) + '">Skip for now <span aria-hidden="true">›</span></button>' : ''));
	}

	function postScreen(p) {
		var waiting = waitingKey(p.key);
		var open = T.open[p.key] || '';
		var out = itemBar(p.key) + showToast() + '<h1 tabindex="-1">' + esc(p.title) + '</h1>' +
			'<p class="ez-lead">' + (p.past ? 'It was set to go out on <b>' + esc(p.when) + '</b>.' + (waiting ? ' We’ll pick a new day once you answer.' : '') : 'It goes out on <b>' + esc(p.when) + '</b>.') + '</p>' +
			(p.updated ? '<p class="ez-flag">We changed this post since you last saw it. Please look again.</p>' : '') +
			media(p.media, p.tall) +
			(p.words ? '<div class="ez-words"><b>The words with it</b><p>' + esc(p.words) + '</p></div>' : '');
		if (!waiting) {
			var c = find(p.key) || p;
			return out + '<div class="ez-card ez-status">' + chip(c.state, c.who) + (c.note ? '<p>Your note: “' + esc(c.note) + '”</p>' : '') +
				'<p class="ez-soft">Changed your mind? Call or text us and we’ll take care of it.</p></div>' + help();
		}
		if (open === 'change') {
			return out + '<section class="ez-card">' + box('change-' + p.key, 'What should we change?', '') +
				'<div class="ez-actions"><button type="button" class="ez-btn ez-go" data-send="change" data-key="' + esc(p.key) + '">Send</button><button type="button" class="ez-btn ez-other" data-shut="' + esc(p.key) + '">Cancel</button></div></section>' + help();
		}
		if (open === 'skip') {
			return out + '<section class="ez-card">' + box('skip-' + p.key, 'Want to tell us why?', '', true) +
				'<div class="ez-actions"><button type="button" class="ez-btn ez-go" data-send="skip" data-key="' + esc(p.key) + '">Don’t post it</button><button type="button" class="ez-btn ez-other" data-shut="' + esc(p.key) + '">Cancel</button></div></section>' + help();
		}
		return out + '<section class="ez-card"><h2>Can we post it?</h2><div class="ez-actions">' +
			'<button type="button" class="ez-btn ez-go" data-do="yes" data-key="' + esc(p.key) + '"><span aria-hidden="true">✓</span> Yes, post it</button>' +
			'<button type="button" class="ez-btn ez-other" data-openbox="change" data-key="' + esc(p.key) + '">Ask for a change</button>' +
			'<button type="button" class="ez-btn ez-other" data-openbox="skip" data-key="' + esc(p.key) + '">Don’t post it</button></div></section>' + help();
	}

	function planScreen(p) {
		var waiting = waitingKey(p.key);
		var open = T.open[p.key] || '';
		var rows = '<ul class="ez-rows ez-plan">' + p.items.map(function (r) {
			var nk = 'need-' + p.key.slice(5) + '-' + r.key;
			return '<li><div class="ez-row is-static">' + thumb(r.img, r.card) + '<span class="ez-row-text"><b>' + esc(r.when) + '</b><span>' + esc(r.what) + '</span>' +
				(waitingKey(nk) ? '<button type="button" class="ez-link ez-inline" data-go="item:' + esc(nk) + '">Send us a photo for this one</button>' : '') + '</span></div></li>';
		}).join('') + '</ul>';
		var out = itemBar(p.key) + showToast() + '<h1 tabindex="-1">Here’s our plan for ' + esc(p.month) + '.</h1>' +
			'<p class="ez-lead">We want to post ' + plural(p.items.length, 'time', 'times') + '. ' + esc(p.goal) + '</p>' +
			(p.updated ? '<p class="ez-flag">We changed this plan since you last saw it. Please look again.</p>' : '') +
			'<section class="ez-card">' + rows + '<p class="ez-soft">You’ll still see each post before it goes out.</p></section>';
		if (!waiting) {
			var c = find(p.key) || p;
			return out + '<div class="ez-card ez-status">' + chip(c.state) + '<p class="ez-soft">Changed your mind? Call or text us and we’ll take care of it.</p></div>' + help();
		}
		if (open === 'change') {
			return out + '<section class="ez-card">' + box('change-' + p.key, 'What should we change?', 'Tell us which post, and what you want instead.') +
				'<div class="ez-actions"><button type="button" class="ez-btn ez-go" data-send="change" data-key="' + esc(p.key) + '">Send</button><button type="button" class="ez-btn ez-other" data-shut="' + esc(p.key) + '">Cancel</button></div></section>' + help();
		}
		return out + '<section class="ez-card"><h2>Does this look good?</h2><div class="ez-actions">' +
			'<button type="button" class="ez-btn ez-go" data-do="yes" data-key="' + esc(p.key) + '"><span aria-hidden="true">✓</span> Yes, looks good</button>' +
			'<button type="button" class="ez-btn ez-other" data-openbox="change" data-key="' + esc(p.key) + '">Ask for a change</button></div></section>' + help();
	}

	function needScreen(q) {
		return itemBar(q.key) + showToast() + '<h1 tabindex="-1">Can you send us a photo?</h1>' +
			'<p class="ez-lead">For ' + esc(q.why) + ', we need a photo of ' + esc(q.what) + '.</p>' +
			'<section class="ez-card"><div class="ez-actions"><button type="button" class="ez-btn ez-go" data-go="photos:' + esc(q.key) + '">Send photos</button>' +
			'<button type="button" class="ez-btn ez-other" data-do="none" data-key="' + esc(q.key) + '">I don’t have one</button></div></section>' + help();
	}

	function item(key) {
		var q = find(key);
		if (!q) { return home(); }
		if (q.kind === 'post') { return postScreen(q); }
		if (q.kind === 'plan') { return planScreen(q); }
		return needScreen(q);
	}

	function picker() {
		var p = T.picked;
		var out = '<div class="ez-field"><label class="ez-btn ' + (p.length ? 'ez-other' : 'ez-go') + ' ez-pick-btn" for="pick">' + (p.length ? 'Choose different photos' : 'Choose photos') + '</label>' +
			'<input class="ez-pick" type="file" id="pick" multiple accept="image/*,video/*">' +
			(T.toobig ? '<p class="ez-nudge" role="alert">One of those is too big to send here. Call or text us and we’ll help you send it.</p>' : '') +
			(T.notmedia ? '<p class="ez-nudge" role="alert">We left out ' + plural(T.notmedia, 'file that isn’t a photo or video', 'files that aren’t photos or videos') + '. Only photos and videos can be sent here.</p>' : '') + '</div>';
		if (!p.length) { return out; }
		out += '<p><b>' + plural(p.length, 'photo or video', 'photos and videos') + ' picked.</b></p><div class="ez-thumbs">' + p.map(function (f) {
			return '<div>' + (f.url ? '<img src="' + f.url + '" alt="' + esc(f.name) + '">' : '<span>Video</span>') + '</div>';
		}).join('') + '</div>' +
			'<div class="ez-field"><p class="ez-q" id="q-people">Are there people in them?</p><div class="ez-toggle" role="group" aria-labelledby="q-people">' +
			toggle('people', 'no', 'No people') + toggle('people', 'yes', 'Yes, there are people') + '</div></div>';
		if (T.people === 'yes') {
			out += '<div class="ez-field"><p class="ez-q" id="q-ok">Is everyone OK being posted online?</p><p class="ez-soft">If there are kids, a parent has to say yes.</p><div class="ez-toggle" role="group" aria-labelledby="q-ok">' +
				toggle('ok', 'yes', 'Yes, everyone is OK') + toggle('ok', 'no', 'No, or I’m not sure') + '</div>' +
				(T.ok === 'no' ? '<p class="ez-soft">That’s fine. We’ll keep them and won’t post the people in them.</p>' : '') + '</div>';
		}
		if (T.need === 'people') { out += '<p class="ez-nudge" role="alert">Please answer the question' + (T.people === 'yes' ? 's' : '') + ' above, then press Send.</p>'; }
		return out;
	}

	function toggle(name, val, label) {
		var on = T[name] === val;
		return '<button type="button" class="ez-opt' + (on ? ' is-on' : '') + '" aria-pressed="' + on + '" data-set="' + name + '" data-val="' + val + '">' + (on ? '<span aria-hidden="true">✓</span> ' : '') + esc(label) + '</button>';
	}

	function photos(key) {
		var q = key ? find(key) : null;
		return back() + showToast() + eb('Send photos') + '<h1 tabindex="-1">Send us photos</h1>' +
			'<p class="ez-lead">' + (q ? 'For ' + esc(q.why) + ': ' + esc(q.what) + '. ' : '') + 'Pick them from your phone. The originals are best.</p>' +
			'<section class="ez-card">' + picker() + (T.picked.length ? box('from', 'What are they from?', 'Like “Saturday’s quinceañera.”', true) +
			'<div class="ez-actions"><button type="button" class="ez-btn ez-go" data-sendfiles="photos">Send ' + (T.picked.length === 1 ? 'it' : 'them') + '</button></div>' : '') + '</section>' + help();
	}

	function ask() {
		var list = D.coming.asked;
		return back() + showToast() + eb('Ask for a post') + '<h1 tabindex="-1">Ask us for a post</h1>' +
			'<p class="ez-lead">Tell us what to post about, the way you’d tell a friend. Add the date if there is one. We’ll pick where it goes.</p>' +
			'<section class="ez-card">' + box('ask', 'What should we post about?', 'For example: “Our Valentine’s dinner, before February 14.”') +
			'<p class="ez-q">Photos for it <span class="ez-soft">(you can skip this)</span></p>' + picker() +
			'<div class="ez-actions"><button type="button" class="ez-btn ez-go" data-sendfiles="ask">Send</button></div></section>' +
			(list.length ? '<section class="ez-card" aria-labelledby="ez-asked"><h2 id="ez-asked">What you’ve asked for</h2><ul class="ez-asked">' + list.map(function (a) {
				return '<li><p><b>“' + esc(a.what) + '”</b> <span class="ez-soft">' + esc(a.on) + '</span></p><p class="' + (a.done ? 'ez-ok' : 'ez-wait') + '">' + esc(a.line) + (a.word ? ' ' + esc(a.word) : '') + '</p>' +
					(a.done ? '' : (a.nudged || T.nudge[a.id] ? '<p class="ez-ok"><span aria-hidden="true">✓</span> We’ll get back to you.</p>' : '<button type="button" class="ez-link" data-nudge="' + a.id + '">Ask how it’s going</button>')) + '</li>';
			}).join('') + '</ul></section>' : '') + help();
	}

	function sendingScreen() {
		var s = sending;
		return '<h1 tabindex="-1">Sending…</h1><p class="ez-lead">' + (s.n > 1 ? 'Sending ' + s.i + ' of ' + s.n + '. ' : '') + 'Please keep this page open.</p>' +
			'<div class="ez-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + Math.round(s.pct * 100) + '"><span style="width:' + Math.round(s.pct * 100) + '%"></span></div>';
	}

	function failed() {
		return '<h1 tabindex="-1">We couldn’t send that.</h1><p class="ez-lead">Check your internet connection, then try again. Nothing you picked or wrote is lost.</p>' +
			'<div class="ez-actions"><button type="button" class="ez-btn ez-go" data-retry="1">Try again</button><button type="button" class="ez-btn ez-other" data-go="home">Back to the start</button></div>' + help();
	}

	function screen(go) {
		var i = go.indexOf(':');
		var name = i < 0 ? go : go.slice(0, i);
		var arg = i < 0 ? '' : go.slice(i + 1);
		switch (name) {
			case 'plans': return plans();
			case 'calendar': return calScreen();
			case 'report': return report(arg);
			case 'ask': return ask();
			case 'photos': return photos(arg);
			case 'item': return item(arg);
			case 'sending': return sendingScreen();
			case 'failed': return failed();
			default: return home();
		}
	}

	/* ---------- Moving between screens: each one is a history step, so the phone's back button works ---------- */

	function cur() { return stack[stack.length - 1]; }

	/* ---------- The sidebar on a laptop: every part one click away, with what needs them counted ---------- */

	var PARTS = [['home', 'Home'], ['calendar', 'Calendar'], ['report', 'Monthly report'], ['plans', 'Plans'], ['ask', 'Ask for a post'], ['photos', 'Send photos']];

	/** Which part a screen belongs to: the screen itself, or for a post, plan or photo ask, where they opened it from. */
	function part() {
		var i, go, n;
		for (i = stack.length - 1; i >= 0; i--) {
			go = stack[i];
			n = go.split(':')[0];
			if (n === 'photos' && go !== 'photos') { continue; }
			if (PARTS.some(function (p) { return p[0] === n; })) { return n; }
		}
		return 'home';
	}

	function sidebar() {
		var b = D.brand || {};
		var q = needs();
		var on = part();
		var count = {
			home: q.length,
			plans: D.coming.plans.filter(function (p) { return p.state === 'waiting'; }).length,
			photos: q.filter(function (x) { return x.kind === 'need'; }).length
		};
		var brand = b.logo ? '<img class="ez-sb-logo" src="' + esc(b.logo) + '" alt="' + esc(b.name) + '">' : '<p class="ez-sb-name">' + esc(b.name) + '</p>';
		return '<div class="ez-sb-in"><div class="ez-sb-brand">' + brand + '<p class="ez-sb-sub">' + bolt() + 'Social center</p></div><ul class="ez-sb-list">' + PARTS.map(function (p) {
			var n = count[p[0]] || 0;
			return '<li><button type="button" class="ez-sb-item" data-go="' + p[0] + '"' + (on === p[0] ? ' aria-current="page"' : '') + (sending ? ' disabled' : '') + '>' + esc(p[1]) +
				(n ? '<span class="ez-badge" aria-hidden="true">' + n + '</span><span class="ez-sr">, ' + n + (n === 1 ? ' needs' : ' need') + ' you</span>' : '') + '</button></li>';
		}).join('') + '</ul><p class="ez-sb-help">' + helpWords() + '</p>' + whoLine('ez-sb-who') + '</div>';
	}

	function draw() {
		var go = cur();
		var n = go.split(':')[0];
		var top = n === 'calendar' || n === 'report' || n === 'plans' || n === 'ask' || go === 'photos';
		root.className = 'ez' + (go === 'home' || go === 'posts' || n === 'calendar' ? ' is-wide' : '') + (top ? ' is-top' : '');
		root.innerHTML = screen(go);
		if (side && app) {
			side.innerHTML = sidebar();
			side.hidden = false;
			app.classList.add('has-sb');
		}
		var h = root.querySelector('h1');
		if (h) { h.focus({ preventScroll: true }); }
	}
	function show(go, replace) {
		if (replace) {
			stack[stack.length - 1] = go;
			if (hist) { try { history.replaceState({ go: go }, ''); } catch (e) { hist = false; } }
		} else {
			stack.push(go);
			if (hist) { try { history.pushState({ go: go }, ''); } catch (e) { hist = false; } }
		}
		draw();
		window.scrollTo(0, 0);
	}
	window.addEventListener('popstate', function (e) {
		if (!D) { return; }
		if (sending) { try { history.pushState({ go: 'sending' }, ''); } catch (err) { hist = false; } return; }
		if (stack.length > 1) { stack.pop(); }
		var go = (e.state && e.state.go) || 'home';
		stack[stack.length - 1] = go;
		draw();
		window.scrollTo(0, 0);
	});

	/** After an answer: the item that came after it in line, else the first still waiting, else home. */
	function onward(from, after) {
		var n = after && after !== from && waitingKey(after) ? after : nextKey(from);
		show(n ? 'item:' + n : 'home', true);
	}

	/* ---------- Answers ---------- */

	function answer(doWhat, key, note) {
		if (busy) { return; }
		var q = find(key);
		var after = nextKey(key);
		api({ do: doWhat, key: key, note: note || '' }).then(function (res) {
			if (!res) { return; }
			if (!res.ok) {
				if (res.error === 'note') { T.need = (doWhat === 'change' ? 'change-' : 'skip-') + key; draw(); return; }
				show('failed', false);
				T.retry = function () { answer(doWhat, key, note); };
				return;
			}
			delete T.open[key];
			delete T.keep['change-' + key];
			delete T.keep['skip-' + key];
			T.need = false;
			if (res.said === 'stale') {
				toast = { text: 'Someone already answered that one, so we kept their answer.', plain: true };
			} else if (doWhat === 'yes') {
				toast = { text: q && q.kind === 'plan' ? 'Thank you. We’ll start making these posts.' : 'Thank you. We’ll post it on ' + (q ? q.when : 'its day') + '.', undo: key };
			} else if (doWhat === 'change') {
				toast = { text: 'Thank you. We’ll change it and show you again before it goes out.', undo: key };
			} else if (doWhat === 'skip') {
				toast = { text: 'OK. We won’t post it.', undo: key, plain: true };
			} else if (doWhat === 'none') {
				toast = { text: 'No problem. We’ll use a photo you already gave us.', undo: key };
			}
			onward(key, after);
		});
	}

	function undo(key) {
		if (busy) { return; }
		api({ do: 'undo', key: key }).then(function (res) {
			if (!res) { return; }
			toast = res.ok && res.said === 'undo' ? { text: 'Taken back. It’s waiting for you again.' } : { text: 'That can’t be taken back here anymore. Call or text us and we’ll fix it.', plain: true };
			show('item:' + key, true);
		});
	}

	/* ---------- Photos and requests ---------- */

	function sendFiles(kind) {
		var text = (T.keep.ask || '').trim();
		if (kind === 'ask' && !text) { T.need = 'ask'; draw(); return; }
		if (T.picked.length && (!T.people || (T.people === 'yes' && !T.ok))) { T.need = 'people'; draw(); return; }
		T.need = false;
		var files = T.picked;
		var total = files.reduce(function (s, f) { return s + (f.id ? 0 : f.file.size); }, 0) || 1;
		var done = 0;
		sending = { n: files.length, i: 0, pct: 0 };
		show('sending', true);

		function finish() {
			var ids = files.filter(function (f) { return f.id; }).map(function (f) { return f.id; });
			var bad = files.filter(function (f) { return f.bad; }).length;
			var body = { files: ids, people: T.people, ok: T.ok, from: (T.keep.from || '').trim() };
			if (kind === 'ask') { body.do = 'ask'; body.text = text; } else { body.do = 'photos'; body.key = T.forKey; }
			var after = kind === 'photos' && T.forKey ? nextKey(T.forKey) : '';
			if (kind === 'photos' && !ids.length) {
				sending = null;
				T.toobig = true;
				show(T.forKey ? 'photos:' + T.forKey : 'photos', true);
				return;
			}
			api(body).then(function (res) {
				sending = null;
				if (!res) { return; }
				if (!res.ok) { T.retry = function () { sendFiles(kind); }; show('failed', true); return; }
				var sentNote = bad ? ' ' + plural(bad, 'file', 'files') + ' didn’t send. Call or text us and we’ll help.' : '';
				var forKey = T.forKey;
				T.picked = []; T.people = ''; T.ok = ''; T.forKey = ''; T.toobig = false; T.notmedia = 0;
				delete T.keep.from;
				if (kind === 'ask') {
					delete T.keep.ask;
					toast = { text: 'Thank you. We got it. We’ll get started and let you know.' + sentNote };
					show('ask', true);
					return;
				}
				var sentFiles = files.filter(function (f) { return f.id; });
				var vids = sentFiles.filter(function (f) { return (f.file.type || '').indexOf('video/') === 0; }).length;
				var pics = sentFiles.length - vids;
				toast = { text: 'Thank you. We got your ' + [pics ? plural(pics, 'photo', 'photos') : '', vids ? plural(vids, 'video', 'videos') : ''].filter(Boolean).join(' and ') + '.' + sentNote };
				if (forKey) { onward(forKey, after); } else { show('home', true); }
			});
		}

		function one(i) {
			if (i >= files.length) { finish(); return; }
			var f = files[i];
			sending.i = i + 1;
			if (f.id || f.bad) { one(i + 1); return; }
			draw();
			upload(f.file, function (loaded) {
				sending.pct = Math.min(1, (done + loaded) / total);
				var bar = root.querySelector('.ez-progress span');
				if (bar) { bar.style.width = Math.round(sending.pct * 100) + '%'; }
			}).then(function (res) {
				if (res.ok) { f.id = res.id; done += f.file.size; one(i + 1); return; }
				if (res.error === 'network') {
					sending = null;
					T.retry = function () { sendFiles(kind); };
					show('failed', true);
					return;
				}
				f.bad = true;
				done += f.file.size;
				one(i + 1);
			});
		}
		one(0);
	}

	/* ---------- Clicks and typing ---------- */

	function onClick(e) {
		var b = e.target.closest('button');
		if (!b || busy || sending) { return; }
		var d = b.dataset;
		if (d.signin) { signinAct(d.signin); return; }
		if (d.back) {
			if (hist && stack.length > 1) { history.back(); } else { if (stack.length > 1) { stack.pop(); } draw(); }
			return;
		}
		if (d.go) {
			if (d.go.indexOf('photos') === 0) {
				var k = d.go.slice(7);
				if (k !== T.forKey || cur().indexOf('photos') !== 0) { T.picked = []; T.people = ''; T.ok = ''; T.toobig = false; T.notmedia = 0; }
				T.forKey = k;
			}
			if (d.go === 'ask' && cur() !== 'ask') { T.picked = []; T.people = ''; T.ok = ''; T.toobig = false; T.notmedia = 0; T.forKey = ''; }
			T.need = false;
			if (d.go === cur()) { window.scrollTo(0, 0); var h = root.querySelector('h1'); if (h) { h.focus({ preventScroll: true }); } return; }
			show(d.go, cur() === 'failed');
			return;
		}
		if (d.view) { T.cal.view = d.view; remember('scout_social_view', d.view); calDraw('[data-view="' + d.view + '"]'); return; }
		if (d.cal) { calMove(Number(d.cal)); calDraw('[data-cal="' + d.cal + '"]'); return; }
		if (d.pick) { T.cal.pick = d.pick; calDraw('[data-pick="' + d.pick + '"]'); return; }
		if (d.swap) { show(d.swap, true); return; }
		if (d.do) { answer(d.do, d.key, ''); return; }
		if (d.openbox) { T.open[d.key] = d.openbox; T.need = false; draw(); var t = root.querySelector('textarea'); if (t) { t.focus(); } return; }
		if (d.shut) { delete T.open[d.shut]; T.need = false; draw(); return; }
		if (d.send) {
			var note = (T.keep[d.send + '-' + d.key] || '').trim();
			if (d.send === 'change' && !note) { T.need = 'change-' + d.key; draw(); return; }
			answer(d.send, d.key, note);
			return;
		}
		if (d.undo) { undo(d.undo); return; }
		if (d.set) { T[d.set] = d.val; if (d.set === 'people' && d.val === 'no') { T.ok = ''; } if (T.need === 'people') { T.need = false; } draw(); return; }
		if (d.sendfiles) { sendFiles(d.sendfiles); return; }
		if (d.nudge) {
			T.nudge[d.nudge] = true;
			api({ do: 'nudge', id: Number(d.nudge) }).then(function (res) { if (res) { draw(); } });
			return;
		}
		if (d.retry && T.retry) { var r = T.retry; T.retry = null; r(); }
	}
	root.addEventListener('click', onClick);
	if (side) { side.addEventListener('click', onClick); }

	root.addEventListener('input', function (e) {
		var k = e.target.getAttribute('data-keep');
		if (k) { T.keep[k] = e.target.value; }
	});

	root.addEventListener('change', function (e) {
		if (e.target.id !== 'pick') { return; }
		var max = (D && D.maxUpload) || 0;
		var files = Array.prototype.slice.call(e.target.files || []);
		var media = files.filter(function (f) { return /^(image|video)\//.test(f.type || ''); });
		T.notmedia = files.length - media.length;
		T.toobig = media.some(function (f) { return max && f.size > max; });
		T.picked = media.filter(function (f) { return !max || f.size <= max; }).map(function (f) {
			return { file: f, name: f.name, url: f.type.indexOf('image/') === 0 ? URL.createObjectURL(f) : '' };
		});
		T.people = ''; T.ok = ''; T.need = false;
		draw();
	});

	/* ---------- Start ---------- */

	/* ---------- Signing in: the link, then a code we email them ---------- */

	var NET = 'We couldn’t reach the page. Check your internet connection, then try again.';

	function signinScreen() {
		var h = S.help || {};
		var helpLine = h.phone ? 'Stuck? Call or text us at <a href="tel:' + esc(h.tel) + '">' + esc(h.phone) + '</a>' : 'Stuck? Call or text the person who sent you this link.';
		var top = '<header class="ez-head ez-head-in"><span class="ez-made">' + (S.scout ? '<i class="ez-bolt" aria-hidden="true"></i>' : '') + 'Social center</span></header>';
		var err = S.err ? '<p class="ez-nudge" role="alert">' + esc(S.err) + '</p>' : '';
		if (S.step === 'code') {
			return top + '<section class="ez-card ez-signin">' + eb('Step 2 of 2') + '<h1 tabindex="-1">Check your email.</h1>' +
				'<p class="ez-lead">If <b>' + esc(S.email) + '</b> is on our list, we just sent it a 6-digit code. It works for 15 minutes.</p>' +
				'<form class="ez-field" data-form="code" novalidate><label for="ez-code">Your code</label>' +
				'<input class="ez-input ez-code" id="ez-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required>' + err +
				'<div class="ez-actions"><button type="submit" class="ez-btn ez-go">Sign in</button></div></form>' +
				'<p class="ez-signin-more"><button type="button" class="ez-link ez-inline" data-signin="resend">Send a new code</button><button type="button" class="ez-link ez-inline" data-signin="other">Use a different email</button></p></section>' +
				'<p class="ez-help">Nothing came? Check your spam folder. ' + helpLine + '</p>';
		}
		return top + '<section class="ez-card ez-signin">' + eb('Step 1 of 2') + '<h1 tabindex="-1">Sign in to see your posts.</h1>' +
			'<p class="ez-lead">Type your email and we’ll send you a code. You’ll stay signed in here after that.</p>' +
			'<form class="ez-field" data-form="email" novalidate><label for="ez-email">Your email</label>' +
			'<input class="ez-input" id="ez-email" name="email" type="email" inputmode="email" autocomplete="email" autocapitalize="off" spellcheck="false" value="' + esc(S.email) + '" required>' + err +
			'<div class="ez-actions"><button type="submit" class="ez-btn ez-go">Send me a code</button></div></form></section>' +
			'<p class="ez-help">' + helpLine + '</p>';
	}

	function drawSignin() {
		document.title = 'Sign in: Social center';
		if (side && app) { side.hidden = true; app.classList.remove('has-sb'); }
		root.className = 'ez is-top';
		root.innerHTML = signinScreen();
		var f = root.querySelector('input');
		if (f) { f.focus({ preventScroll: true }); }
	}

	/** The site asked them to sign in: on first visit, after Sign out, or when Scout signed them out. */
	function signin(res) {
		D = null;
		stack = ['home'];
		S.help = res.help || null;
		S.scout = !!res.scout;
		S.step = 'email';
		S.err = '';
		drawSignin();
	}

	function sendCode() {
		if (S.sentAt && Date.now() - S.sentAt < 60000) {
			S.err = 'We just sent one. Give it a minute to arrive, then try again.';
			drawSignin();
			return;
		}
		S.err = '';
		api({ do: 'code', email: S.email }).then(function (res) {
			if (!res || res.error === 'network') { S.err = NET; drawSignin(); return; }
			S.step = 'code';
			S.sentAt = Date.now();
			drawSignin();
		});
	}

	function verify(code) {
		api({ do: 'verify', email: S.email, code: code }).then(function (res) {
			if (res && res.ok && res.queue) { S.err = ''; S.sentAt = 0; begin(); return; }
			S.err = !res || res.error === 'network' ? NET : 'That code didn’t work. Check the newest email from us, or send a new code.';
			drawSignin();
		});
	}

	function signinAct(what) {
		if (what === 'resend') { sendCode(); return; }
		if (what === 'other') { S.step = 'email'; S.err = ''; drawSignin(); return; }
		if (what === 'out') {
			api({ do: 'signout' }).then(function (res) { signin(res && res.signin ? res : {}); S.email = ''; drawSignin(); });
		}
	}

	root.addEventListener('submit', function (e) {
		var f = e.target.closest('form[data-form]');
		if (!f) { return; }
		e.preventDefault();
		if (busy) { return; }
		if (f.getAttribute('data-form') === 'email') {
			S.email = (f.elements.email.value || '').trim();
			if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(S.email)) { S.err = 'Type your whole email, like name@example.com.'; drawSignin(); return; }
			S.sentAt = 0;
			sendCode();
			return;
		}
		var code = (f.elements.code.value || '').replace(/\D/g, '');
		if (code.length !== 6) { S.err = 'The code is 6 numbers. You’ll find it in the email from us.'; drawSignin(); return; }
		verify(code);
	});

	/* ---------- Start ---------- */

	function begin() {
		document.title = (D.brand && D.brand.name ? D.brand.name + ': ' : '') + 'Social center';
		stack = ['home'];
		try { history.replaceState({ go: 'home' }, '', window.location.pathname); } catch (e) { hist = false; }
		draw();
	}

	api({ do: 'load' }).then(function (res) {
		if (!res) { return; }
		if (!res.ok) { root.innerHTML = failed(); T.retry = function () { window.location.reload(); }; return; }
		begin();
	});
}());
