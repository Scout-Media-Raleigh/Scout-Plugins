/* Social review page (scout-social). Draws the page from the data the server sends after it
   checks the private link or cookie. Ported from the mockup Joy approved on 2026-11-24. */
(function () {
	'use strict';

	var root = document.getElementById('sr');
	var data = null;
	var ui = { view: 'list', filter: 'waiting', asking: 0, mode: 'changes', askErr: false, confirm: null, month: '', busy: false, said: '' };
	var CAMP_DOTS = ['var(--sh-data-4)', 'var(--sh-data-5)', 'var(--sh-data-2)', 'var(--sh-data-1)', 'var(--sh-data-3)'];
	var FILTERS = [['waiting', 'Waiting on you'], ['approved', 'Approved'], ['changes', 'Changes asked'], ['skipped', 'Not posting'], ['posted', 'Posted'], ['all', 'Everything']];
	var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function call(body) {
		ui.busy = true;
		root.setAttribute('aria-busy', 'true');
		return fetch(window.location.pathname, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-Scout-Social': '1' },
			body: JSON.stringify(body)
		}).then(function (r) { return r.json(); }).catch(function () {
			return { ok: false, error: 'network' };
		}).then(function (res) {
			ui.busy = false;
			root.removeAttribute('aria-busy');
			return res;
		});
	}

	function expired() {
		document.title = 'This link has expired';
		root.innerHTML = '<section class="sr-card sr-expired"><h1>This link has expired.</h1><p>Ask Scout for a new one.</p></section>';
	}

	function posted(p) { return p.state === 'approved' && p.past; }

	function matches(p) {
		if (ui.filter === 'all') { return true; }
		if (ui.filter === 'posted') { return posted(p); }
		if (ui.filter === 'approved') { return p.state === 'approved' && !p.past; }
		return p.state === ui.filter;
	}

	function campDot(name) {
		var i = 0, n;
		for (n = 0; n < data.campaigns.length; n++) {
			if (data.campaigns[n].key === name) { return name === '' ? 'var(--sh-text-3)' : CAMP_DOTS[i % CAMP_DOTS.length]; }
			if (data.campaigns[n].key !== '') { i++; }
		}
		return 'var(--sh-text-3)';
	}

	function who(name) { return name && name === data.me ? 'You' : (name || 'Someone'); }

	function media(p) {
		if (!p.media.length) {
			return '<div class="sr-media sr-nopic"><p class="sr-ph">No picture with this post</p></div>';
		}
		var items = p.media.map(function (m, i) {
			var alt = p.media.length > 1 ? 'Picture ' + (i + 1) + ' of ' + p.media.length + ' for this post' : 'The picture for this post';
			return m.type === 'video'
				? '<video src="' + esc(m.url) + '" controls playsinline preload="metadata" aria-label="' + esc(alt.replace('Picture', 'Video')) + '"></video>'
				: '<img src="' + esc(m.url) + '" alt="' + esc(alt) + '" loading="lazy" decoding="async">';
		}).join('');
		var more = p.media.length > 1 ? '<p class="sr-count">' + p.media.length + ' pictures. Swipe to see them all.</p>' : '';
		return '<div class="sr-media sr-' + p.shape + (p.media.length > 1 ? ' sr-strip' : '') + '">' + items + '</div>' + more;
	}

	function statusLine(p) {
		if (p.state === 'approved' && p.answer) {
			return '<p class="sr-status sr-ok"><span aria-hidden="true">✓</span> ' + esc(who(p.answer.who)) + ' approved this on ' + esc(p.answer.on) + '. ' +
				(p.past ? 'It went out ' + esc(p.short) + '.' : 'It will post ' + esc(p.short) + '.') + '</p>';
		}
		if (p.state === 'changes' && p.answer) {
			return '<p class="sr-status sr-chg"><span aria-hidden="true">▲</span> ' + esc(who(p.answer.who)) + ' asked for changes on ' + esc(p.answer.on) +
				': “' + esc(p.answer.note) + '” We’ll send a new version.</p>';
		}
		if (p.state === 'skipped' && p.answer) {
			return '<p class="sr-status sr-skip"><span aria-hidden="true">✗</span> ' + esc(who(p.answer.who)) + ' said not to post this on ' + esc(p.answer.on) +
				(p.answer.note ? ': “' + esc(p.answer.note) + '”' : '.') + ' It won’t go out.</p>';
		}
		return '';
	}

	function where(p) {
		if (posted(p)) { return 'Went out on <b>' + esc(p.network) + '</b> on <b>' + esc(p.when) + '</b>.'; }
		if (p.past) {
			return 'Was set to go on <b>' + esc(p.network) + '</b> on <b>' + esc(p.when) + '</b>.' +
				(p.state === 'waiting' ? ' It won’t go out until you approve it.' : '');
		}
		return 'Goes on <b>' + esc(p.network) + '</b> on <b>' + esc(p.when) + '</b>.';
	}

	function card(p) {
		var actions = '';
		if (p.state === 'waiting') {
			var skip = ui.mode === 'skip';
			actions = ui.asking === p.id
				? '<div class="sr-ask"><label for="note-' + p.id + '">' + (skip ? 'Why not? (optional)' : 'What should we change?') + '</label>' +
					'<textarea id="note-' + p.id + '" rows="3" placeholder="' + (skip ? 'For example: we are already sold out.' : 'For example: use a different photo, or change the date.') + '"' + (ui.askErr ? ' aria-invalid="true" aria-describedby="err-' + p.id + '"' : '') + '></textarea>' +
					(ui.askErr ? '<p class="sr-err" id="err-' + p.id + '">Please tell us what to change, so we know what to fix.</p>' : '') +
					'<div class="sr-actions"><button type="button" class="sr-btn sr-primary" data-send="' + p.id + '">' + (skip ? 'Don’t post it' : 'Send to Scout') + '</button>' +
					'<button type="button" class="sr-btn sr-link" data-cancel>Cancel</button></div></div>'
				: '<div class="sr-actions"><button type="button" class="sr-btn sr-primary" data-approve="' + p.id + '">Approve</button>' +
					'<button type="button" class="sr-btn sr-ghost" data-ask="' + p.id + '">Ask for changes</button>' +
					'<button type="button" class="sr-btn sr-link" data-skip="' + p.id + '">Don’t post this</button></div>';
		}
		var due = p.state === 'waiting'
			? '<span class="sr-due' + (p.late ? ' sr-late' : '') + '">' + (p.late ? '<b>Late.</b> ' : '') + 'Please review by ' + esc(p.by_text) + '.</span>'
			: '';
		var camp = p.campaign || 'Everyday posts';
		return '<article class="sr-post" id="post-' + p.id + '" tabindex="-1">' + '<div class="sr-pic">' + media(p) + '</div>' +
			'<div class="sr-body">' +
			(p.updated ? '<p class="sr-updated"><span aria-hidden="true">●</span> We updated this post. Please look again.</p>' : '') +
			'<p class="sr-where">' + where(p) + '</p>' +
			(p.caption ? '<p class="sr-caption">' + esc(p.caption) + '</p>' : '') +
			'<div class="sr-meta"><span class="sr-chip"><i class="sr-dot" style="background:' + campDot(p.campaign) + '"></i>' + esc(camp) + '</span>' + due + '</div>' +
			statusLine(p) + actions + '</div></article>';
	}

	function renderList() {
		var list = data.posts.filter(matches).slice().sort(function (a, b) {
			var wa = a.state === 'waiting' ? 0 : 1, wb = b.state === 'waiting' ? 0 : 1;
			if (wa !== wb) { return wa - wb; }
			return wa === 0 ? (a.by < b.by ? -1 : a.by > b.by ? 1 : 0) : (a.day < b.day ? -1 : a.day > b.day ? 1 : 0);
		});
		if (!list.length) {
			return '<p class="sr-empty">' + (ui.filter === 'waiting' ? 'Nothing is waiting on you right now.' : 'Nothing here right now.') + '</p>';
		}
		return list.map(card).join('');
	}

	function renderCal() {
		var months = data.months, i = months.indexOf(ui.month);
		if (i < 0) { i = Math.max(0, months.indexOf(data.today.slice(0, 7))); ui.month = months[i]; }
		var y = +ui.month.slice(0, 4), m = +ui.month.slice(5, 7) - 1;
		var start = new Date(y, m, 1).getDay(), days = new Date(y, m + 1, 0).getDate();
		var cells = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].map(function (d) { return '<div class="sr-dow" aria-hidden="true">' + d + '</div>'; }).join('');
		for (var b = 0; b < start; b++) { cells += '<div class="sr-day sr-out" aria-hidden="true"></div>'; }
		for (var d = 1; d <= days; d++) {
			var key = ui.month + '-' + (d < 10 ? '0' : '') + d;
			var ps = data.posts.filter(function (p) { return p.day === key && matches(p); });
			cells += '<div class="sr-day' + (key === data.today ? ' sr-today' : '') + '"><span class="sr-n">' + d + '</span>' + ps.map(function (p) {
				var mark = p.state === 'approved' ? '✓ ' : p.state === 'changes' ? '▲ ' : p.state === 'skipped' ? '✗ ' : '';
				return '<button type="button" class="sr-pill" data-open="' + p.id + '" aria-label="' + esc(p.network + ', ' + p.when + ', ' + (p.state === 'waiting' ? 'waiting on you' : p.state === 'approved' ? 'approved' : p.state === 'skipped' ? 'not posting' : 'changes asked')) + '">' +
					'<i class="sr-dot" style="background:' + p.dot + '"></i>' + (mark ? '<b class="sr-mk" aria-hidden="true">' + mark.trim() + '</b>' : '') + '<span>' + esc(p.network) + '</span></button>';
			}).join('') + '</div>';
		}
		return '<div class="sr-cal-head"><h2>' + MONTHS[m] + ' ' + y + '</h2><div class="sr-actions">' +
			'<button type="button" class="sr-btn sr-ghost sr-sq" data-month="-1" aria-label="Previous month"' + (i <= 0 ? ' disabled' : '') + '>‹</button>' +
			'<button type="button" class="sr-btn sr-ghost sr-sq" data-month="1" aria-label="Next month"' + (i >= months.length - 1 ? ' disabled' : '') + '>›</button></div></div>' +
			'<p class="sr-hint">Tap a post to open it.</p><div class="sr-cal">' + cells + '</div>';
	}

	function renderCamp() {
		if (!data.campaigns.length) { return '<p class="sr-empty">Nothing here right now.</p>'; }
		return data.campaigns.map(function (c) {
			var ps = data.posts.filter(function (p) { return c.ids.indexOf(p.id) !== -1; });
			var ok = ps.filter(function (p) { return p.state === 'approved'; }).length;
			var wait = ps.filter(function (p) { return p.state === 'waiting'; });
			var conf = '';
			if (ui.confirm === c.name) {
				conf = '<div class="sr-confirm"><p>Approve all ' + wait.length + ' waiting ' + (wait.length === 1 ? 'post' : 'posts') + ' in ' + esc(c.name) + '?</p>' +
					'<div class="sr-actions"><button type="button" class="sr-btn sr-primary" data-all="' + esc(c.name) + '">Yes, approve ' + wait.length + '</button>' +
					'<button type="button" class="sr-btn sr-link" data-cancel>Cancel</button></div></div>';
			} else if (wait.length) {
				conf = '<div class="sr-actions"><button type="button" class="sr-btn sr-ghost" data-confirm="' + esc(c.name) + '">Approve all ' + wait.length + ' waiting</button></div>';
			}
			var dates = c.first === c.last ? c.first : c.first + ' to ' + c.last;
			return '<section class="sr-camp"><div class="sr-camp-top"><div><h2><i class="sr-dot" style="background:' + campDot(c.key) + '"></i>' + esc(c.name) + '</h2>' +
				'<p class="sr-goal">' + (c.goal ? esc(c.goal) + ' ' : '') + esc(dates) + '.</p></div>' +
				'<span class="sr-chip">' + ok + ' of ' + ps.length + ' approved</span></div>' +
				'<div class="sr-bar" role="img" aria-label="' + ok + ' of ' + ps.length + ' approved"><i style="width:' + (ps.length ? ok / ps.length * 100 : 0) + '%"></i></div>' +
				'<ul class="sr-mini">' + ps.map(function (p) {
					var st = posted(p) ? '✓ Posted' : p.state === 'approved' ? '✓ Approved' : p.state === 'changes' ? '▲ Changes asked' : p.state === 'skipped' ? '✗ Not posting' : (p.late ? '<b>Late</b>' : 'Waiting on you');
					return '<li><button type="button" class="sr-row" data-open="' + p.id + '"><span>' + esc(p.network) + ', ' + esc(p.short) + '</span><span>' + st + '</span></button></li>';
				}).join('') + '</ul>' + conf + '</section>';
		}).join('');
	}

	function lead() {
		var text = esc(data.lead);
		if (data.firstBy) { text = text.replace(esc(data.firstBy), '<span class="sr-when">' + esc(data.firstBy) + '</span>'); }
		return text;
	}

	function render() {
		var b = data.brand;
		var logo = b.logo
			? '<img class="sr-logo" src="' + esc(b.logo) + '" alt="" width="40" height="40">'
			: '<span class="sr-logo sr-initial" aria-hidden="true">' + esc((b.name || '?').charAt(0)) + '</span>';
		var seg = [['list', 'List'], ['cal', 'Calendar'], ['camp', 'Campaigns']].map(function (v) {
			return '<button type="button" data-view="' + v[0] + '" aria-pressed="' + (ui.view === v[0]) + '">' + v[1] + '</button>';
		}).join('');
		var opts = FILTERS.map(function (f) {
			return '<option value="' + f[0] + '"' + (ui.filter === f[0] ? ' selected' : '') + '>' + f[1] + '</option>';
		}).join('');
		var view = ui.view === 'list' ? renderList() : ui.view === 'cal' ? renderCal() : renderCamp();
		document.title = 'Social posts for your review · ' + b.name;
		root.innerHTML =
			(data.preview ? '<p class="sr-preview"><b>Preview.</b> You are signed in to the dashboard, so you see this page as a reviewer would. ' +
				(data.linksOn ? 'Reviewer links are on.' : 'Reviewer links are off, so only Scout can open it.') + ' Your answers are saved under your name.</p>' : '') +
			'<header class="sr-top"><div class="sr-brand">' + logo + '<div><p class="sr-name">' + esc(b.name) + '</p><p class="sr-sub">Social posts for your review</p></div></div>' +
			'<h1 class="sr-lead">' + lead() + '</h1>' + (data.updated ? '<p class="sr-updated-at">' + esc(data.updated) + '</p>' : '') +
			'<div class="sr-controls"><div class="sr-seg" role="group" aria-label="How to show the posts">' + seg + '</div>' +
			(ui.view === 'camp' ? '' : '<label class="sr-filter">Show <select id="sr-filter">' + opts + '</select></label>') + '</div></header>' +
			'<p class="sr-said" role="status">' + esc(ui.said) + '</p>' +
			'<section class="sr-view" aria-label="Posts">' + view + '</section>' +
			'<p class="sr-foot">' + esc(window.location.host) + '</p>';
	}

	function apply(res, after) {
		if (!res || res.expired) { expired(); return; }
		if (!res.ok) {
			if (res.error === 'note') { ui.askErr = true; render(); return; }
			ui.said = 'That didn’t go through. Please check your connection and try again.';
			render();
			return;
		}
		data = res;
		var s = res.said || '';
		ui.said = s === 'approved' ? 'Approved. Thank you.'
			: s === 'changes' ? 'Sent. We’ll send a new version.'
			: s === 'skipped' ? 'Got it. This one won’t go out.'
			: s === 'stale' ? 'That post changed while you were looking. Here is the latest.'
			: s.indexOf('all:') === 0 ? 'Approved ' + s.slice(4) + (s.slice(4) === '1' ? ' post.' : ' posts.') + ' Thank you.'
			: '';
		render();
		if (after) { after(); }
	}

	function openPost(id) {
		ui.view = 'list';
		ui.filter = 'all';
		render();
		var el = document.getElementById('post-' + id);
		if (el) { el.scrollIntoView({ block: 'center' }); el.focus({ preventScroll: true }); }
	}

	root.addEventListener('click', function (e) {
		var t = e.target.closest('button');
		if (!t || ui.busy || t.disabled) { return; }
		var d = t.dataset;
		if (d.view) { ui.view = d.view; ui.asking = 0; ui.confirm = null; ui.said = ''; render(); return; }
		if (d.month) {
			var i = data.months.indexOf(ui.month) + (+d.month);
			if (i >= 0 && i < data.months.length) { ui.month = data.months[i]; render(); }
			return;
		}
		if (d.open) { openPost(+d.open); return; }
		if (d.approve) { ui.asking = 0; call({ do: 'approve', id: +d.approve }).then(function (r) { apply(r); }); return; }
		if (d.ask || d.skip) {
			ui.asking = +(d.ask || d.skip); ui.mode = d.skip ? 'skip' : 'changes'; ui.askErr = false; render();
			var ta = document.getElementById('note-' + ui.asking);
			if (ta) { ta.focus(); }
			return;
		}
		if ('cancel' in d) { ui.asking = 0; ui.confirm = null; ui.askErr = false; render(); return; }
		if (d.send) {
			var box = document.getElementById('note-' + d.send);
			var note = box ? box.value.trim() : '';
			if (!note && ui.mode !== 'skip') { ui.askErr = true; render(); var again = document.getElementById('note-' + d.send); if (again) { again.focus(); } return; }
			call({ do: ui.mode === 'skip' ? 'skip' : 'changes', id: +d.send, note: note }).then(function (r) {
				if (r && r.ok) { ui.asking = 0; ui.askErr = false; }
				apply(r);
			});
			return;
		}
		if (d.confirm) { ui.confirm = d.confirm; render(); return; }
		if (d.all) {
			var c = data.campaigns.filter(function (x) { return x.name === d.all; })[0];
			if (!c) { return; }
			var ids = data.posts.filter(function (p) { return c.ids.indexOf(p.id) !== -1 && p.state === 'waiting'; }).map(function (p) { return p.id; });
			ui.confirm = null;
			call({ do: 'approve_all', campaign: c.key, ids: ids }).then(function (r) { apply(r); });
		}
	});

	root.addEventListener('change', function (e) {
		if (e.target.id === 'sr-filter') { ui.filter = e.target.value; ui.said = ''; render(); }
	});

	// First visit from a private link: hand the key over once, then drop it from the address bar.
	var params = new URLSearchParams(window.location.search);
	var key = params.get('k') || '';
	call({ do: 'load', k: key }).then(function (r) {
		if (key && r && (r.ok || r.expired) && window.history.replaceState) {
			params.delete('k');
			var q = params.toString();
			window.history.replaceState(null, '', window.location.pathname + (q ? '?' + q : '') + window.location.hash);
		}
		// Nothing waiting: open on everything coming up instead of an empty list.
		if (r && r.ok && !r.posts.some(function (p) { return p.state === 'waiting'; })) { ui.filter = 'all'; }
		apply(r);
	});
})();
