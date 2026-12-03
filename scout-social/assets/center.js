/* Social center page (scout-social). A small dashboard for the client: what needs them first,
   then their posts, plans, requests and photos, each a click away (Joy, 2026-12-03: "make it
   more dashboard-y... make it click through able, just make it clear what they need to do").
   Draws only from the data the server sends after the private link or cookie checks out. */
(function () {
	'use strict';

	var root = document.getElementById('ez');
	var D = null;
	var T = { keep: {}, open: {}, picked: [], people: '', ok: '', forKey: '', nudge: {}, toobig: false, need: false };
	var toast = null;
	var busy = false;
	var sending = null;
	var stack = ['home'];
	var hist = true;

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
			if (res && res.expired) { expired(res.help); return null; }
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

	function help() {
		var h = (D && D.help) || {};
		return '<p class="ez-help">' + (h.phone ? 'Stuck? Call or text us at <a href="tel:' + esc(h.tel) + '">' + esc(h.phone) + '</a>' : 'Stuck? Call or text the person who sent you this link.') + '</p>';
	}

	function head() {
		var b = D.brand || {};
		var logo = b.logo ? '<img class="ez-logo" src="' + esc(b.logo) + '" alt="' + esc(b.name) + '">' : '<p class="ez-brand">' + esc(b.name) + '</p>';
		return '<header class="ez-head">' + logo + '</header>' +
			(D.preview ? '<p class="ez-preview">You’re previewing this page as Scout. Your answers show in To do and send no email.' + (D.linksOn ? '' : ' Reviewer links are off, so only Scout can open it.') + '</p>' : '');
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
			planning: ['is-off', '', 'Still planning']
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
		var top;
		if (q.length) {
			top = '<h1 tabindex="-1">Hi ' + esc(D.me) + '.</h1><p class="ez-lead">' + plural(q.length, 'thing needs', 'things need') + ' you. It takes about ' + plural(mins, 'minute', 'minutes') + '.</p>' +
				'<section class="ez-card" aria-labelledby="ez-needs"><h2 id="ez-needs">Needs you</h2><ul class="ez-rows">' + q.map(needRow).join('') + '</ul>' +
				'<button type="button" class="ez-btn ez-go" data-go="item:' + esc(q[0].key) + '">Start with the first one</button></section>';
		} else {
			top = '<h1 tabindex="-1">Hi ' + esc(D.me) + '.</h1><div class="ez-card ez-clear"><span class="ez-big-tick" aria-hidden="true">✓</span><p class="ez-lead">You’re all set. Nothing needs you right now.</p></div>';
		}
		var waitingPosts = c.posts.filter(function (p) { return p.state === 'waiting'; }).length;
		var plansLine = c.plans.length ? c.plans.map(function (p) {
			return p.month + (p.state === 'waiting' ? ' needs you' : p.state === 'yes' ? ' is set' : p.state === 'change' ? ': we’re changing it' : ': we’re still making it');
		}).join('. ') + '.' : 'Your next plan shows here when it’s ready.';
		var open = c.asked.filter(function (a) { return !a.done; }).length;
		var tiles = [
			['posts', 'Your posts', c.posts.length ? plural(c.posts.length, 'post', 'posts') + ' coming up.' + (waitingPosts ? ' ' + waitingPosts + ' need' + (waitingPosts === 1 ? 's' : '') + ' you.' : '') : 'Your posts show here when they’re ready.'],
			['plans', 'Your plans', plansLine],
			['ask', 'Ask us for a post', open ? plural(open, 'thing', 'things') + ' you asked for. See where each one stands.' : 'Tell us what to post about.'],
			['photos', 'Send us photos', c.sent ? 'You’ve sent us ' + plural(c.sent, 'photo or video', 'photos and videos') + '. Thank you.' : 'Originals from your phone are best.']
		];
		return head() + showToast() + top +
			'<div class="ez-tiles">' + tiles.map(function (t) {
				return '<button type="button" class="ez-tile" data-go="' + t[0] + '"><span class="ez-tile-text"><b>' + esc(t[1]) + '</b><span>' + esc(t[2]) + '</span></span><span class="ez-row-go" aria-hidden="true">›</span></button>';
			}).join('') + '</div>' + help();
	}

	function posts() {
		var list = D.coming.posts;
		return back() + showToast() + '<h1 tabindex="-1">Your posts</h1><p class="ez-lead">Everything going out in the next two months. Tap one to see it.</p>' +
			(list.length ? '<section class="ez-card"><ul class="ez-rows">' + list.map(function (p) {
				return '<li><button type="button" class="ez-row" data-go="item:' + esc(p.key) + '">' + thumb(p.img, '', p.video) +
					'<span class="ez-row-text"><b>' + esc(p.when) + '</b><span>' + esc(p.name) + '</span>' + chip(p.state, p.who) + '</span><span class="ez-row-go" aria-hidden="true">›</span></button></li>';
			}).join('') + '</ul></section>' : '<div class="ez-card"><p>Your posts show here when they’re ready.</p></div>') + help();
	}

	function plans() {
		var list = D.coming.plans;
		return back() + showToast() + '<h1 tabindex="-1">Your plans</h1><p class="ez-lead">What we plan to post each month. Saying yes to a plan says yes to the ideas. You still see each post before it goes out.</p>' +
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
			(nudge ? '<p class="ez-nudge" role="alert">Please write a few words first, then tap Send.</p>' : '') + '</div>';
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
			'<p class="ez-lead">' + (p.past ? 'It was set to go out on <b>' + esc(p.when) + '</b>. We’ll pick a new day once you answer.' : 'It goes out on <b>' + esc(p.when) + '</b>.') + '</p>' +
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
		if (T.need === 'people') { out += '<p class="ez-nudge" role="alert">Please answer the question' + (T.people === 'yes' ? 's' : '') + ' above, then tap Send.</p>'; }
		return out;
	}

	function toggle(name, val, label) {
		var on = T[name] === val;
		return '<button type="button" class="ez-opt' + (on ? ' is-on' : '') + '" aria-pressed="' + on + '" data-set="' + name + '" data-val="' + val + '">' + (on ? '<span aria-hidden="true">✓</span> ' : '') + esc(label) + '</button>';
	}

	function photos(key) {
		var q = key ? find(key) : null;
		return back() + showToast() + '<h1 tabindex="-1">Send us photos</h1>' +
			'<p class="ez-lead">' + (q ? 'For ' + esc(q.why) + ': ' + esc(q.what) + '. ' : '') + 'Pick them from your phone. The originals are best.</p>' +
			'<section class="ez-card">' + picker() + (T.picked.length ? box('from', 'What are they from?', 'Like “Saturday’s quinceañera.”', true) +
			'<div class="ez-actions"><button type="button" class="ez-btn ez-go" data-sendfiles="photos">Send ' + (T.picked.length === 1 ? 'it' : 'them') + '</button></div>' : '') + '</section>' + help();
	}

	function ask() {
		var list = D.coming.asked;
		return back() + showToast() + '<h1 tabindex="-1">Ask us for a post</h1>' +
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
			case 'posts': return posts();
			case 'plans': return plans();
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
	function draw() {
		root.innerHTML = screen(cur());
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

	root.addEventListener('click', function (e) {
		var b = e.target.closest('button');
		if (!b || busy) { return; }
		var d = b.dataset;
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
			show(d.go, cur() === 'failed');
			return;
		}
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
	});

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

	function expired(h) {
		document.title = 'This link has stopped working';
		root.innerHTML = '<div class="ez-card ez-clear"><h1 tabindex="-1">This link has stopped working.</h1>' +
			(h && h.phone ? '<p class="ez-lead">Call or text us at <a href="tel:' + esc(h.tel) + '">' + esc(h.phone) + '</a> and we’ll send you a new one.</p>' : '<p class="ez-lead">Ask the person who sent it for a new one.</p>') + '</div>';
	}

	var key = '';
	try { key = new URLSearchParams(window.location.search).get('k') || ''; } catch (e) { key = ''; }
	api({ do: 'load', k: key }).then(function (res) {
		try { history.replaceState({ go: 'home' }, '', window.location.pathname); } catch (e) { hist = false; }
		if (!res) { return; }
		if (!res.ok) { root.innerHTML = failed(); T.retry = function () { window.location.reload(); }; return; }
		document.title = (D.brand && D.brand.name ? D.brand.name + ': ' : '') + 'your social posts';
		draw();
	});
}());
