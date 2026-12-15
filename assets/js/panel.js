/* Top 2000 Control Center, versie 3: hetzelfde dashboard als de Home Assistant-versie. */
(function () {
	'use strict';

	var cfg = window.npoTop2000 || {};
	var root = document.querySelector('.npo-app');

	function esc(v) {
		return String(v == null ? '' : v).replace(/[&<>"']/g, function (ch) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
		});
	}
	function pad(n) { return String(n).padStart(2, '0'); }
	function fmtTime(iso) {
		if (!iso) return '';
		var d = new Date(iso);
		if (isNaN(d.getTime())) return '';
		try { return d.toLocaleTimeString('nl-NL', { hour: '2-digit', minute: '2-digit' }); } catch (e) { return pad(d.getHours()) + ':' + pad(d.getMinutes()); }
	}
	function airtimeRange(t) {
		if (!t || t.airtime_source !== 'official' || !t.broadcast_start || !t.broadcast_end) return '';
		var a = fmtTime(t.broadcast_start), b = fmtTime(t.broadcast_end);
		return a && b ? a + ' - ' + b : '';
	}
	function airtimeSuffix(t) {
		var range = airtimeRange(t);
		if (range) return ' <span class="npo-muted">' + esc(range) + '</span>';
		if (t && t.estimated_time) return ' <span class="npo-muted">ca. ' + esc(fmtTime(t.estimated_time)) + '</span>';
		return '';
	}
	function fmtDay(ymd) {
		var p = String(ymd).split('-');
		var d = new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2]));
		try { return d.toLocaleDateString('nl-NL', { weekday: 'long', day: 'numeric', month: 'long' }); } catch (e) { return ymd; }
	}
	function fmtDuration(seconds) {
		seconds = Math.max(0, Math.floor(seconds));
		var d = Math.floor(seconds / 86400); seconds -= d * 86400;
		var h = Math.floor(seconds / 3600); seconds -= h * 3600;
		var m = Math.floor(seconds / 60); var s = seconds - m * 60;
		return { days: d, hours: h, minutes: m, seconds: s };
	}
	function changeText(change) {
		if (change == null) return '';
		if (change > 0) return '▲ ' + change;
		if (change < 0) return '▼ ' + Math.abs(change);
		return '= 0';
	}

	/* ------------------------------------------------------------------
	 * Compacte widget
	 * --------------------------------------------------------------- */
	if (!root) {
		var compact = document.querySelector('[data-compact]');
		if (compact) {
			fetch(cfg.rest || '/wp-json/npo-top2000/v1/', { headers: {} });
			fetch((cfg.rest || '/wp-json/npo-top2000/v1/') + 'state').then(function (r) { return r.json(); }).then(function (s) {
				var target = compact.querySelector('[data-compact-tekst]');
				if (!target) return;
				if (s.phase === 'countdown') {
					target.textContent = 'Countdown naar 25 december';
				} else if (s.now && s.now.playing_music) {
					target.textContent = s.now.artist + ' - ' + s.now.title + (s.now.position ? ' (#' + s.now.position + ')' : '');
				} else {
					target.textContent = 'Nu op NPO Radio 2';
				}
			}).catch(function () {});
		}
		return;
	}

	var REST = cfg.rest || root.getAttribute('data-rest') || '/wp-json/npo-top2000/v1/';
	var NONCE = cfg.nonce || '';
	var STREAM = cfg.stream || 'https://icecast.omroep.nl/radio2-bb-mp3';

	var cardEls = Array.prototype.slice.call(root.querySelectorAll('.npo-card'));
	var CARD_IDS = cardEls.map(function (c) { return c.getAttribute('data-card'); });
	var CORE = ['music', 'program', 'countdown', 'tracks', 'progress'];
	var TV_CARDS = ['music', 'countdown', 'program', 'tracks', 'recent', 'progress'];
	var TV_PRESETS = {
		standard: { label: 'Standaard', order: ['music', 'countdown', 'program', 'tracks', 'recent', 'progress'], hidden: ['recent'], cover: 'large', font: 'auto', nextAuto: false },
		queue: { label: 'Lange speellijst', order: ['music', 'program', 'recent', 'progress', 'countdown', 'tracks'], hidden: ['recent'], cover: 'large', font: 'auto', nextAuto: true },
		artwork: { label: 'Albumhoes centraal', order: ['music', 'program', 'tracks', 'recent', 'progress', 'countdown'], hidden: ['recent', 'program', 'tracks'], cover: 'xl', font: 'auto', nextAuto: false },
		compact: { label: 'Compact overzicht', order: ['music', 'countdown', 'program', 'tracks', 'recent', 'progress'], hidden: [], cover: 'normal', font: 'normal', nextAuto: true }
	};
	var DEFAULTS = {
		order: CARD_IDS.slice(),
		hidden: [],
		compact: false,
		next: Number(root.getAttribute('data-next')) || 5,
		recent: Number(root.getAttribute('data-recent')) || 4
	};

	var state = null;
	var stateAt = 0;
	var clockOffset = 0;
	var spoiler = false;
	try { spoiler = localStorage.getItem('npo-top2000.spoiler.v1') === 'true'; } catch (e) {}
	var activeList = {};
	var votesData = null;
	var favData = null;
	var timelineOffset = 0;
	var planning = { day: null, offset: 0 };
	var ranking = { q: '', offset: 0 };
	var insights = { year: 0, tab: 'artiesten' };
	var coverCache = {};
	var loaded = { planning: false, ranking: false, insights: false, timeline: false };

	try { coverCache = JSON.parse(localStorage.getItem('npo-top2000.covers.v1') || '{}') || {}; } catch (e) { coverCache = {}; }

	function profile() { return window.matchMedia('(max-width: 760px)').matches ? 'mobile' : 'desktop'; }
	function isTv() { return root.classList.contains('tv-mode'); }
	function activeProfile() { return isTv() ? 'fullscreen' : profile(); }
	function layoutKey(prof) { return 'npo-top2000.layout.v1.' + (prof || activeProfile()); }
	function tvDefaults(preset) {
		var p = TV_PRESETS[preset] ? preset : 'standard';
		var d = TV_PRESETS[p];
		return {
			order: d.order.slice(),
			hidden: d.hidden.slice(),
			compact: false,
			next: 5,
			recent: 3,
			preset: p,
			cover: d.cover,
			font: d.font,
			header: true,
			nextAuto: !!d.nextAuto,
			customOrder: false
		};
	}
	function validateFullscreen(stored) {
		var base = tvDefaults(stored && stored.preset);
		if (!stored || typeof stored !== 'object') return base;
		var order = Array.isArray(stored.order) ? stored.order.filter(function (id, i, a) { return TV_CARDS.indexOf(id) >= 0 && a.indexOf(id) === i; }) : base.order.slice();
		base.order.forEach(function (id) { if (order.indexOf(id) < 0) order.push(id); });
		base.order = order;
		base.customOrder = !!stored.customOrder || order.join(',') !== tvDefaults(base.preset).order.join(',');
		base.hidden = Array.isArray(stored.hidden) ? stored.hidden.filter(function (id) { return TV_CARDS.indexOf(id) >= 0 && id !== 'music'; }) : base.hidden;
		base.cover = ['normal', 'large', 'xl'].indexOf(stored.cover) >= 0 ? stored.cover : base.cover;
		base.font = ['auto', 'normal', 'large'].indexOf(stored.font) >= 0 ? stored.font : base.font;
		base.header = typeof stored.header === 'boolean' ? stored.header : base.header;
		base.nextAuto = typeof stored.nextAuto === 'boolean' ? stored.nextAuto : base.nextAuto;
		base.next = Math.max(1, Math.min(50, Number(stored.next) || base.next));
		base.recent = Math.max(1, Math.min(50, Number(stored.recent) || base.recent));
		return base;
	}
	function loadLayout(prof) {
		prof = prof || activeProfile();
		var stored = null;
		try { stored = JSON.parse(localStorage.getItem(layoutKey(prof)) || 'null'); } catch (e) {}
		if (prof === 'fullscreen') return validateFullscreen(stored);
		if (stored && Array.isArray(stored.order)) {
			var known = stored.order.filter(function (id) { return CARD_IDS.indexOf(id) >= 0; });
			CARD_IDS.forEach(function (id) { if (known.indexOf(id) < 0) known.push(id); });
			return {
				order: known,
				hidden: Array.isArray(stored.hidden) ? stored.hidden : [],
				compact: !!stored.compact,
				next: Math.max(1, Math.min(50, Number(stored.next) || DEFAULTS.next)),
				recent: Math.max(1, Math.min(50, Number(stored.recent) || DEFAULTS.recent))
			};
		}
		return JSON.parse(JSON.stringify(DEFAULTS));
	}
	function saveLayout() {
		try { localStorage.setItem(layoutKey(), JSON.stringify(layout)); } catch (e) {}
	}
	var layout = loadLayout();

	function fullscreenPlacement(lay, vis) {
		var placement = {}, rows = 1;
		var preset = lay.preset || 'standard';
		if (lay.customOrder) {
			var ordered = lay.order.filter(function (id) { return vis.indexOf(id) >= 0; });
			var tall = preset === 'queue' && ordered.length > 1 ? ordered.pop() : null;
			var width = tall ? 8 : 12;
			var topCount = !tall && preset !== 'artwork' && ordered.length > 1 ? 2 : 1;
			var upper = ordered.slice(0, topCount), lower = ordered.slice(topCount);
			rows = lower.length ? 2 : 1;
			if (upper.length === 2) {
				placement[upper[0]] = { column: [1, 9], row: [1, 2] };
				placement[upper[1]] = { column: [9, 13], row: [1, 2] };
			} else if (upper.length) {
				placement[upper[0]] = { column: [1, width + 1], row: [1, 2] };
			}
			lower.forEach(function (id, i) {
				placement[id] = { column: [1 + Math.floor(i * width / lower.length), 1 + Math.floor((i + 1) * width / lower.length)], row: [2, 3] };
			});
			if (tall) placement[tall] = { column: [9, 13], row: [1, rows + 1] };
			return { placement: placement, rows: rows };
		}
		var has = function (id) { return vis.indexOf(id) >= 0; };
		var queue = preset === 'queue' && has('tracks');
		var right = queue ? 8 : 12;
		var countdown = !queue && preset !== 'artwork' && has('countdown');
		var lower = ['program', 'tracks', 'recent', 'progress', 'countdown'].filter(function (id) {
			return has(id) && !(queue && id === 'tracks') && !(countdown && id === 'countdown');
		});
		rows = lower.length ? 2 : 1;
		var musicEnd = countdown ? 8 : right;
		placement.music = { column: [1, musicEnd + 1], row: [1, 2] };
		if (countdown) placement.countdown = { column: [9, 13], row: [1, 2] };
		if (queue) placement.tracks = { column: [9, 13], row: [1, rows + 1] };
		lower.forEach(function (id, i) {
			placement[id] = { column: [1 + Math.floor(i * right / lower.length), 1 + Math.floor((i + 1) * right / lower.length)], row: [2, 3] };
		});
		return { placement: placement, rows: rows };
	}
	function fitTracks() {
		if (!isTv() || !layout.nextAuto) return;
		var card = root.querySelector('[data-card="tracks"]');
		if (!card || !card.classList.contains('is-tv-visible') || !card.clientHeight) return;
		var list = card.querySelector('.npo-next');
		if (!list) return;
		var rows = Array.prototype.slice.call(list.querySelectorAll('li'));
		if (!rows.length) return;
		list.scrollTop = 0;
		rows.forEach(function (li) { li.hidden = false; });
		var bottom = card.getBoundingClientRect().bottom;
		var pad = parseFloat(window.getComputedStyle(card).paddingBottom) || 0;
		var count = 0;
		rows.forEach(function (li) {
			if (count === 0 || li.getBoundingClientRect().bottom <= bottom - pad + 1) count++;
		});
		rows.forEach(function (li, i) { li.hidden = i >= count; });
	}
	function applyFullscreenLayout(grid) {
		root.classList.remove('compact-layout');
		var visibleIds = layout.order.filter(function (id) { return TV_CARDS.indexOf(id) >= 0 && layout.hidden.indexOf(id) < 0; });
		CARD_IDS.forEach(function (id) {
			var el = grid.querySelector('[data-card="' + id + '"]');
			if (!el) return;
			el.classList.remove('is-hidden');
			el.style.gridColumn = '';
			el.style.gridRow = '';
			el.classList.toggle('is-tv-visible', visibleIds.indexOf(id) >= 0);
		});
		var res = fullscreenPlacement(layout, visibleIds);
		Object.keys(res.placement).forEach(function (id) {
			var el = grid.querySelector('[data-card="' + id + '"]');
			if (!el) return;
			el.style.gridColumn = res.placement[id].column.join(' / ');
			el.style.gridRow = res.placement[id].row.join(' / ');
		});
		grid.setAttribute('data-tv-rows', String(res.rows));
		root.dataset.tvPreset = layout.preset || 'standard';
		root.dataset.tvCover = layout.cover || 'large';
		root.dataset.tvFont = layout.font || 'auto';
		root.classList.toggle('tv-no-header', !layout.header);
		if (layout.nextAuto) window.requestAnimationFrame(fitTracks);
	}

	function applyLayout() {
		var grid = root.querySelector('.npo-grid');
		if (isTv()) {
			applyFullscreenLayout(grid);
		} else {
			root.classList.remove('tv-no-header');
			CARD_IDS.forEach(function (id) {
				var el = grid.querySelector('[data-card="' + id + '"]');
				if (!el) return;
				el.classList.remove('is-tv-visible');
				el.style.gridColumn = '';
				el.style.gridRow = '';
			});
			layout.order.forEach(function (id) {
				var el = grid.querySelector('[data-card="' + id + '"]');
				if (el) grid.appendChild(el);
			});
			CARD_IDS.forEach(function (id) {
				var el = grid.querySelector('[data-card="' + id + '"]');
				if (!el) return;
				var hidden = layout.hidden.indexOf(id) >= 0;
				el.classList.toggle('is-hidden', hidden);
			});
			grid.removeAttribute('data-tv-rows');
			root.classList.toggle('compact-layout', !!layout.compact);
		}
		var compactBtn = root.querySelector('[data-tool="compact"]');
		if (compactBtn) compactBtn.setAttribute('aria-pressed', String(!!layout.compact && !isTv()));
		var spoilerBtn = root.querySelector('[data-tool="spoiler"]');
		if (spoilerBtn) {
			spoilerBtn.setAttribute('aria-pressed', String(spoiler));
			spoilerBtn.classList.toggle('is-on', spoiler);
		}
	}
	function visible(id) {
		if (isTv()) return layout.order.indexOf(id) >= 0 && layout.hidden.indexOf(id) < 0;
		return layout.hidden.indexOf(id) < 0;
	}

	function toast(msg) {
		var el = root.querySelector('[data-toast]');
		if (!el) return;
		el.textContent = msg;
		el.hidden = false;
		clearTimeout(el._t);
		el._t = setTimeout(function () { el.hidden = true; }, 3200);
	}

	function apiUrl(path) {
		if (REST.indexOf('?') < 0) return REST + path;
		var q = path.indexOf('?');
		var route = q < 0 ? path : path.slice(0, q);
		var extra = q < 0 ? '' : path.slice(q + 1);
		var u = new URL(REST, window.location.href);
		u.searchParams.set('rest_route', (u.searchParams.get('rest_route') || '').replace(/\/$/, '') + '/' + route);
		if (extra) extra.split('&').forEach(function (pair) {
			var kv = pair.split('=');
			u.searchParams.append(decodeURIComponent(kv[0]), decodeURIComponent(kv.slice(1).join('=') || ''));
		});
		return u.toString();
	}
	function api(path, options) {
		options = options || {};
		var headers = options.headers || {};
		if (options.method && options.method !== 'GET' && NONCE) headers['X-WP-Nonce'] = NONCE;
		if (options.body) headers['Content-Type'] = 'application/json';
		options.headers = headers;
		return fetch(apiUrl(path), options).then(function (r) {
			return r.json().then(function (data) {
				if (!r.ok) {
					var msg = (data && data.message) ? data.message : ('Fout ' + r.status);
					throw new Error(msg);
				}
				return data;
			});
		});
	}

	function nowMs() { return Date.now() + clockOffset; }

	/* ------------------------------------------------------------------
	 * Afbeeldingen
	 * --------------------------------------------------------------- */
	function getCover(artist, title) {
		var key = (artist || '') + '|' + (title || '');
		if (!artist || !title) return Promise.resolve(null);
		if (coverCache[key] === '') return Promise.resolve(null);
		if (coverCache[key]) return Promise.resolve(coverCache[key]);
		return api('cover?artist=' + encodeURIComponent(artist) + '&title=' + encodeURIComponent(title)).then(function (r) {
			var url = (r && r.url) || null;
			coverCache[key] = url || '';
			try { localStorage.setItem('npo-top2000.covers.v1', JSON.stringify(coverCache)); } catch (e) {}
			return url;
		}).catch(function () { return null; });
	}
	function applyCover(el, artist, title, direct) {
		if (!el) return;
		var artwork = root.getAttribute('data-artwork') !== '0';
		if (!artwork) { el.hidden = true; return; }
		if (direct) { el.innerHTML = '<img alt="" src="' + esc(direct) + '">'; return; }
		getCover(artist, title).then(function (url) {
			if (url) el.innerHTML = '<img alt="" src="' + esc(url) + '">';
			else el.innerHTML = '<span class="npo-cover__leeg">♪</span>';
		});
	}

	/* ------------------------------------------------------------------
	 * Status en spelers
	 * --------------------------------------------------------------- */
	function activeNow() {
		if (!state) return null;
		if (state.test.active && !spoiler && state.test.payload) {
			return Object.assign({}, state.now, state.test.payload, { __test: true });
		}
		return state.now;
	}
	function activeRank() {
		var a = activeNow();
		if (!a) return null;
		if (spoiler) {
			return (!a.__test && a.ranking_active && a.position != null) ? Number(a.position) : null;
		}
		var p = a.position != null ? a.position : a.historical_position;
		return p == null ? null : Number(p);
	}
	function maskPos(position) {
		if (position == null) return '';
		if (spoiler) {
			var r = activeRank();
			if (r == null || Number(position) < r) return '•••';
		}
		return '#' + position;
	}
	function showPos(position) {
		if (position == null) return false;
		if (spoiler) {
			var r = activeRank();
			if (r == null || Number(position) < r) return false;
		}
		return true;
	}

	var audio = null;
	var volume = 0.5;
	try {
		var bewaard = Number(localStorage.getItem('npo-top2000.volume.v1'));
		if (isFinite(bewaard) && bewaard >= 0 && bewaard <= 100) volume = bewaard / 100;
	} catch (e) {}
	function player() {
		if (!audio) {
			audio = new Audio(STREAM);
			audio.preload = 'none';
			audio.volume = volume;
		}
		return audio;
	}

	function playerHtml() {
		return '<div class="npo-player">' +
			'<button type="button" class="npo-btn npo-btn--rood" data-act="play">Luisteren</button>' +
			'<button type="button" class="npo-btn" data-act="stop">Stop</button>' +
			'<input class="npo-range" type="range" min="0" max="100" value="' + Math.round(volume * 100) + '" data-act="volume" aria-label="Volume">' +
			'</div>';
	}

	/* ------------------------------------------------------------------
	 * Kaarten
	 * --------------------------------------------------------------- */
	function badgeHtml(obj, opts) {
		opts = opts || {};
		if (!obj) return '';
		var out = '';
		if (obj.new_since_previous && !spoiler) out += '<span class="npo-badge npo-badge--nieuw">Nieuw</span>';
		if (obj.previous_position != null && !spoiler) {
			out += '<span class="npo-badge">Vorig jaar #' + obj.previous_position + (obj.position_change != null ? ' ' + changeText(obj.position_change) : '') + '</span>';
		}
		if (obj.best_position != null && !spoiler) out += '<span class="npo-badge">Beste #' + obj.best_position + '</span>';
		if (obj.history && obj.history.length && !spoiler) out += '<span class="npo-badge">' + obj.history.length + '× in de lijst</span>';
		return out ? '<div class="npo-badges">' + out + '</div>' : '';
	}

	function renderMusic() {
		var body = root.querySelector('[data-body="music"]');
		var a = activeNow();
		if (!a || !a.connected) {
			body.innerHTML = '<p class="npo-muted">Geen verbinding met NPO Radio 2.</p>' + playerHtml();
			return;
		}
		var label = { news: 'Nieuws', advertisement: 'Reclame', program: 'Programma', unknown: 'Onbekende muziek' }[a.broadcast_type] || '';
		var html = '<div class="npo-music">';
		html += '<div class="npo-cover" data-cover></div>';
		html += '<div class="npo-music__meta">';
		if (a.playing_music) {
			html += '<div class="npo-nowartist">' + esc(a.artist) + '</div>';
			html += '<div class="npo-nowtitle">' + esc(a.title) + '</div>';
		} else {
			html += '<div class="npo-nowartist">' + esc(label || a.artist || 'NPO Radio 2') + '</div>';
			html += '<div class="npo-nowtitle">' + esc(a.title || '') + '</div>';
		}
		if (state.program && state.program.title) {
			html += '<div class="npo-muted">' + esc(state.program.title) + (state.program.presenters ? ' · ' + esc(state.program.presenters) : '') + '</div>';
		}
		html += '<div class="npo-progress"><span style="width:' + Math.max(0, Math.min(100, Number(a.progress) || 0)) + '%"></span></div>';
		var r = activeRank();
		if (r != null) html += '<div class="npo-badges"><span class="npo-badge npo-badge--pos">#' + r + '</span></div>';
		if (a.playing_music && r != null) html += badgeHtml(a);
		if (a.__test) html += '<p class="npo-muted">Testmodus: vaste testwaarden.</p>';
		html += '</div></div>' + playerHtml();
		body.innerHTML = html;
		applyCover(body.querySelector('[data-cover]'), a.artist, a.title, a.image || null);
	}

	function renderTicker() {
		var el = root.querySelector('[data-ticker]');
		if (!el) return;
		var t = state.ticker;
		var show = !!t && t.position != null && (state.phase === 'live' || state.test.active);
		el.hidden = !show;
		var track = el.querySelector('[data-ticker-track]');
		if (!track) return;
		if (!show) {
			track.innerHTML = '';
			track.removeAttribute('data-key');
			return;
		}
		var key = [spoiler ? '1' : '0', t.position, t.artist, t.title].concat((t.next || []).map(function (n) { return n.position + ':' + n.artist + ':' + n.title; })).join('|');
		if (track.getAttribute('data-key') === key) return;
		track.setAttribute('data-key', key);

		var items = '<span class="npo-ticker__item npo-ticker__item--now">' +
			'<span class="npo-ticker__tag">NU</span>' +
			'<span class="npo-ticker__pos">' + esc(maskPos(t.position)) + '</span>' +
			'<span class="npo-ticker__name">' + esc(t.artist) + ' – ' + esc(t.title) + '</span></span>';
		(t.next || []).forEach(function (n) {
			items += '<span class="npo-ticker__sep" aria-hidden="true">•</span>' +
				'<span class="npo-ticker__item">' +
				'<span class="npo-ticker__pos">' + esc(maskPos(n.position)) + '</span>' +
				'<span class="npo-ticker__name">' + esc(n.artist) + ' – ' + esc(n.title) + '</span></span>';
		});
		items += '<span class="npo-ticker__sep" aria-hidden="true">•</span>';
		track.innerHTML = '<div class="npo-ticker__group">' + items + '</div>' +
			'<div class="npo-ticker__group" aria-hidden="true">' + items + '</div>';

		var group = track.querySelector('.npo-ticker__group');
		var width = group ? group.scrollWidth : 0;
		var secs = Math.max(18, Math.round(width / 80));
		track.style.animationDuration = secs + 's';
	}

	function renderProgram() {
		var body = root.querySelector('[data-body="program"]');
		var p = state.program;
		if (!p || !p.title) { body.innerHTML = '<p class="npo-muted">Geen programmagegevens beschikbaar.</p>'; return; }
		var html = '<div class="npo-program">';
		if (p.image) html += '<div class="npo-program__img"><img alt="" src="' + esc(p.image) + '"></div>';
		html += '<div class="npo-program__meta">';
		html += '<div class="npo-nowartist">' + esc(p.title) + '</div>';
		if (p.presenters) html += '<div class="npo-muted">' + esc(p.presenters) + '</div>';
		html += '<div class="npo-muted">' + esc(p.timeframe || '') + (p.live ? ' · nu' : ' · hierna') + '</div>';
		html += '<div class="npo-progress"><span style="width:' + Math.max(0, Math.min(100, Number(p.progress) || 0)) + '%"></span></div>';
		if (state.next_program && state.next_program.title) {
			html += '<div class="npo-muted">Hierna: ' + esc(state.next_program.title) + ' (' + esc(state.next_program.start_time || '') + ')</div>';
		}
		html += '</div></div>';
		body.innerHTML = html;
	}

	function renderCountdown() {
		var body = root.querySelector('[data-body="countdown"]');
		var life = state.lifecycle;
		var phase = state.phase;
		var now = nowMs();
		var html = '';
		if (phase === 'countdown') {
			html += '<div class="npo-teller" data-countdown data-target="' + life.start_ts + '">' +
				'<div class="npo-teller__vak"><b data-cd="days">0</b><span>dagen</span></div>' +
				'<div class="npo-teller__vak"><b data-cd="hours">00</b><span>uur</span></div>' +
				'<div class="npo-teller__vak"><b data-cd="minutes">00</b><span>min</span></div>' +
				'<div class="npo-teller__vak"><b data-cd="seconds">00</b><span>sec</span></div>' +
				'</div>';
			html += '<p class="npo-muted">Start: 25 december 00:00</p>';
			if (state.reveal && state.reveal.start) {
				var rs = new Date(state.reveal.start).getTime();
				if (now < rs) {
					html += '<p class="npo-muted">Bekendmaking: 14 december 12:30</p>';
				} else if (state.reveal.end && now <= new Date(state.reveal.end).getTime()) {
					html += '<p class="npo-muted npo-goed">De lijst wordt nu bekendgemaakt (12:30 - 13:00).</p>';
				}
			}
		} else if (phase === 'live') {
			html += '<div class="npo-teller" data-countdown data-target="' + life.end_ts + '">' +
				'<div class="npo-teller__vak"><b data-cd="days">0</b><span>dagen</span></div>' +
				'<div class="npo-teller__vak"><b data-cd="hours">00</b><span>uur</span></div>' +
				'<div class="npo-teller__vak"><b data-cd="minutes">00</b><span>min</span></div>' +
				'<div class="npo-teller__vak"><b data-cd="seconds">00</b><span>sec</span></div>' +
				'</div>';
			html += '<p class="npo-muted">De uitzending loopt. Nog tot 1 januari 00:00.</p>';
		} else {
			html += '<p class="npo-muted">De uitzending is afgelopen.</p>';
		}
		body.innerHTML = html;
	}

	function tickClock() {
		var life = state && state.lifecycle;
		root.querySelectorAll('[data-countdown]').forEach(function (el) {
			var target = Number(el.getAttribute('data-target')) * 1000;
			var rest = (target - nowMs()) / 1000;
			var d = fmtDuration(rest);
			var set = function (k, v) { var b = el.querySelector('[data-cd="' + k + '"]'); if (b) b.textContent = v; };
			set('days', String(d.days));
			set('hours', pad(d.hours));
			set('minutes', pad(d.minutes));
			set('seconds', pad(d.seconds));
		});
		if (state && life) {
			var chip = root.querySelector('[data-chip="phase"]');
			if (chip) {
				var label = state.phase === 'countdown' ? 'COUNTDOWN' : (state.phase === 'live' ? 'LIVE' : 'AFGELOPEN');
				if (chip.textContent !== label) chip.textContent = label;
			}
			var revealEl = root.querySelector('[data-reveal]');
			if (revealEl) {
				var rv = state.reveal;
				var show = false;
				var txt = '';
				if (rv && rv.start && state.phase === 'countdown') {
					var rs = new Date(rv.start).getTime();
					var re = rv.end ? new Date(rv.end).getTime() : rs;
					if (nowMs() >= rs - 86400000 && nowMs() <= re) {
						show = true;
						txt = nowMs() >= rs ? 'De bekendmaking van de Top 2000 is bezig (12:30 - 13:00).' : 'Bekendmaking Top 2000: morgen 12:30 - 13:00.';
					}
				}
				revealEl.hidden = !show;
				if (show) revealEl.textContent = txt;
			}
		}
	}

	function renderTracks() {
		var body = root.querySelector('[data-body="tracks"]');
		var a = activeNow();
		if (state.phase === 'countdown' && !a.__test) {
			body.innerHTML = '<p class="npo-muted">Beschikbaar tijdens de Top 2000.</p>';
			return;
		}
		var list = (a.next_tracks || []);
		if (!list.length) { body.innerHTML = '<p class="npo-muted">Geen gegevens beschikbaar.</p>'; return; }
		var html = '<ul class="npo-lijst npo-next">';
		list.forEach(function (t, i) {
			html += '<li><span class="npo-pos">' + esc(maskPos(t.position)) + '</span>' +
				'<span class="npo-track"><strong>' + esc(t.artist) + '</strong> ' + esc(t.title) +
				(i < 5 && !spoiler ? ' ' + badgeHtml(t) : '') + '</span></li>';
		});
		html += '</ul>';
		body.innerHTML = html;
	}

	function renderRecent() {
		var body = root.querySelector('[data-body="recent"]');
		var a = activeNow();
		if (state.phase === 'countdown' && !a.__test) {
			body.innerHTML = '<p class="npo-muted">Beschikbaar tijdens de Top 2000.</p>';
			return;
		}
		var list = state.recent_tracks || [];
		if (!list.length) { body.innerHTML = '<p class="npo-muted">Nog niets afgespeeld.</p>'; return; }
		var html = '<ul class="npo-lijst">';
		list.slice().reverse().forEach(function (t) {
			html += '<li><span class="npo-pos">' + esc(maskPos(t.position)) + '</span><span class="npo-track"><strong>' + esc(t.artist) + '</strong> ' + esc(t.title) + '</span></li>';
		});
		html += '</ul>';
		body.innerHTML = html;
	}

	function renderProgress() {
		var body = root.querySelector('[data-body="progress"]');
		var p = state.progress;
		var actief = p.active ? ('#' + p.position) : (state.phase === 'countdown' ? 'nog niet begonnen' : '-');
		var html = '<div class="npo-progress npo-progress--groot"><span style="width:' + Number(p.percent || 0) + '%"></span></div>';
		html += '<div class="npo-progress__uitleg"><span>' + Number(p.played) + ' / ' + Number(p.total) + ' gedraaid</span><span>Nu: ' + esc(actief) + '</span></div>';
		html += '<div class="npo-vakken">' +
			'<div class="npo-vak"><b>' + Number(p.played) + '</b><span>gedraaid</span></div>' +
			'<div class="npo-vak"><b>' + Number(p.remaining) + '</b><span>resterend</span></div>' +
			'<div class="npo-vak"><b>' + Number(p.percent) + '%</b><span>voortgang</span></div>' +
			'</div>';
		var msg = '';
		if (state.phase === 'countdown') msg = 'De uitzending begint op 25 december om 00:00.';
		else if (state.phase === 'finished') msg = 'De uitzending is afgelopen.';
		else if (p.active && p.played > 0) msg = 'De uitzending loopt, de eerste noteringen zijn gedraaid.';
		else if (p.active) msg = 'De uitzending is begonnen.';
		else msg = 'De uitzending loopt.';
		html += '<p class="npo-muted">' + esc(msg) + '</p>';
		body.innerHTML = html;
	}

	function renderMonitor() {
		var body = root.querySelector('[data-body="monitor"]');
		var s = state.server || {};
		var rows = [
			['Radiostream', s.stream ? 'online' : 'geen verbinding', !!s.stream],
			['Programma-API', s.program ? 'online' : 'geen verbinding', !!s.program],
			['Ranglijst', state.year ? String(state.year) : '-', !!state.year],
			['Nummers', String(state.total), true],
			['Laatste contact', s.last_contact ? fmtTime(new Date(s.last_contact * 1000).toISOString()) : '-', !!s.last_contact],
			['Matchpercentage', (s.match || 0) + '%', true],
			['Muziekherkenning', (state.now && state.now.playing_music) ? (state.now.artist + ' - ' + state.now.title) : '-', !!(state.now && state.now.playing_music)],
			['Versie', cfg.version || '-', true]
		];
		var html = '';
		rows.forEach(function (r) {
			html += '<div class="npo-monitor__rij"><span>' + esc(r[0]) + '</span><span class="' + (r[2] ? 'npo-goed' : 'npo-fout') + '">' + esc(r[1]) + '</span></div>';
		});
		body.innerHTML = html;
	}

	function renderTimeline() {
		var body = root.querySelector('[data-body="timeline"]');
		if (state.phase !== 'live' && !state.test.active) {
			body.innerHTML = '<p class="npo-muted">Beschikbaar tijdens de Top 2000.</p>';
			return;
		}
		if (!loaded.timeline) {
			loaded.timeline = true;
			body.innerHTML = '<div class="npo-timeline"><p class="npo-muted">Laden…</p></div>';
			loadTimeline();
		} else if (timelineOffset === 0) {
			loadTimeline();
		}
	}
	function loadTimeline() {
		var body = root.querySelector('[data-body="timeline"]');
		if (!body) return;
		api('timeline?offset=' + timelineOffset).then(function (data) {
			var html = '<div class="npo-timeline">';
			if (!data.count) {
				html += '<p class="npo-muted">Nog geen waarnemingen.</p>';
			} else {
				html += '<div class="npo-pager"><button type="button" class="npo-btn npo-btn--klein" data-tl-prev ' + (data.offset <= 0 ? 'disabled' : '') + '>Nieuwer</button>' +
					'<span class="npo-muted">' + (data.offset + 1) + ' - ' + Math.min(data.count, data.offset + 25) + ' van ' + data.count + '</span>' +
					'<button type="button" class="npo-btn npo-btn--klein" data-tl-next ' + (data.offset + 25 >= data.count ? 'disabled' : '') + '>Ouder</button></div>';
				html += '<ul class="npo-lijst">';
				var cur = data.current;
				data.tracks.forEach(function (t) {
					var isCur = cur && Number(cur.position) === Number(t.position) && Number(cur.year) === Number(t.year);
					html += '<li class="' + (isCur ? 'is-nu' : '') + '"><span class="npo-tijd">' + esc(fmtTime(t.observed_at)) + '</span>' +
						'<span class="npo-pos">' + esc(maskPos(t.position)) + '</span>' +
						'<span class="npo-track"><strong>' + esc(t.artist) + '</strong> ' + esc(t.title) + (isCur ? ' <em>nu</em>' : '') + '</span></li>';
				});
				html += '</ul>';
			}
			html += '</div>';
			body.innerHTML = html;
			var prev = body.querySelector('[data-tl-prev]');
			var next = body.querySelector('[data-tl-next]');
			if (prev) prev.onclick = function () { timelineOffset = Math.max(0, timelineOffset - 25); loadTimeline(); };
			if (next) next.onclick = function () { timelineOffset += 25; loadTimeline(); };
		}).catch(function () {
			body.innerHTML = '<p class="npo-muted">Tijdlijn niet beschikbaar.</p>';
		});
	}

	function renderPlanning() {
		var body = root.querySelector('[data-body="planning"]');
		body.innerHTML = '<div class="npo-planning"><p class="npo-muted">Laden…</p></div>';
		loadPlanning();
	}
	function loadPlanning() {
		var body = root.querySelector('[data-body="planning"]');
		if (!body) return;
		loaded.planning = true;
		var url = 'day-planning?offset=' + planning.offset + (planning.day == null ? '' : '&day=' + planning.day);
		api(url).then(function (data) {
			planning.day = data.day;
			var html = '<div class="npo-planning">';
			html += '<div class="npo-pager"><button type="button" class="npo-btn npo-btn--klein" data-day-prev ' + (data.day <= 0 ? 'disabled' : '') + '>‹</button>' +
				'<span class="npo-daylabel">' + esc(fmtDay(data.days[data.day])) + '</span>' +
				'<button type="button" class="npo-btn npo-btn--klein" data-day-next ' + (data.day >= data.days.length - 1 ? 'disabled' : '') + '>›</button></div>';
			if (data.status === 'waiting') html += '<p class="npo-muted">De officiële lijst voor dit jaar staat nog niet online.</p>';
			else if (data.status === 'unavailable') html += '<p class="npo-muted">Planning is beschikbaar zodra de uitzending begint of een nummer speelt.</p>';
			else if (data.status === 'finished') html += '<p class="npo-muted">De uitzending is afgelopen.</p>';
			else if (!data.total) html += '<p class="npo-muted">Geen noteringen op deze dag.</p>';
			else {
				if (data.schedule_source === 'official') html += '<p class="npo-muted">Officiële uitzendplanning per uur.</p>';
				html += '<ul class="npo-lijst npo-planlijst">';
				var ar = activeRank();
				var lastRange = '';
				data.tracks.forEach(function (t) {
					var cur = ar != null && Number(t.position) === Number(ar);
					var range = airtimeRange(t);
					if (range && range !== lastRange) {
						html += '<li class="npo-planuur">' + esc(range) + '</li>';
						lastRange = range;
					}
					html += '<li class="' + (cur ? 'is-nu' : '') + '">' + (range ? '' : '<span class="npo-tijd">' + esc(fmtTime(t.estimated_time)) + '</span>') +
						'<span class="npo-pos">' + esc(maskPos(t.position)) + '</span>' +
						'<span class="npo-track"><strong>' + esc(t.artist) + '</strong> ' + esc(t.title) + '</span></li>';
				});
				html += '</ul>';
				html += '<div class="npo-pager"><button type="button" class="npo-btn npo-btn--klein" data-plan-prev ' + (data.offset <= 0 ? 'disabled' : '') + '>Vorige 50</button>' +
					'<span class="npo-muted">' + (data.offset + 1) + ' - ' + Math.min(data.total, data.offset + 50) + ' van ' + data.total + '</span>' +
					'<button type="button" class="npo-btn npo-btn--klein" data-plan-next ' + (data.offset + 50 >= data.total ? 'disabled' : '') + '>Volgende 50</button></div>';
			}
			html += '</div>';
			body.innerHTML = html;
			var on = function (sel, fn) { var el = body.querySelector(sel); if (el) el.onclick = fn; };
			on('[data-day-prev]', function () { planning.day = Math.max(0, planning.day - 1); planning.offset = 0; loadPlanning(); });
			on('[data-day-next]', function () { planning.day += 1; planning.offset = 0; loadPlanning(); });
			on('[data-plan-prev]', function () { planning.offset = Math.max(0, planning.offset - 50); loadPlanning(); });
			on('[data-plan-next]', function () { planning.offset += 50; loadPlanning(); });
		}).catch(function () {
			body.innerHTML = '<p class="npo-muted">Dagplanning niet beschikbaar.</p>';
		});
	}

	/* Stemlijsten */
	function renderVotes() {
		var body = root.querySelector('[data-body="votes"]');
		if (!state.logged_in) { body.innerHTML = '<p class="npo-muted">Log in om stemlijsten te beheren.</p>'; return; }
		if (!votesData) {
			body.innerHTML = '<p class="npo-muted">Laden…</p>';
			api('votes').then(function (d) { votesData = d; renderVotes(); }).catch(function () { body.innerHTML = '<p class="npo-muted">Stemlijsten niet beschikbaar.</p>'; });
			return;
		}
		var lists = votesData.lists || [];
		var html = '';
		if (!lists.length) {
			html += '<p class="npo-muted">Nog geen stemlijst. Voeg een NPO-link of een eigen lijst toe.</p>';
			html += '<div class="npo-actions"><button type="button" class="npo-btn npo-btn--rood" data-votes-new>Nieuwe stemlijst</button></div>';
			body.innerHTML = html;
			bindVotes(body);
			return;
		}
		var active = activeList.votes && lists.some(function (l) { return l.id === activeList.votes; }) ? activeList.votes : lists[0].id;
		activeList.votes = active;
		if (lists.length > 1) {
			html += '<div class="npo-tabs">';
			lists.forEach(function (l) {
				html += '<button type="button" class="npo-tab' + (l.id === active ? ' is-actief' : '') + '" data-votes-tab="' + esc(l.id) + '">' + esc(l.label) + '</button>';
			});
			html += '</div>';
		}
		var list = lists.filter(function (l) { return l.id === active; })[0] || lists[0];
		var ar = activeRank();
		var playedCount = 0;
		html += '<div class="npo-listhead"><strong>' + esc(list.label) + '</strong><span class="npo-muted">' + list.tracks.length + ' / 35 nummers</span></div>';
		html += '<ul class="npo-lijst npo-votelijst">';
		list.tracks.forEach(function (t) {
			var played = ar != null && t.position != null && Number(t.position) > ar;
			if (played) playedCount++;
			var dist = '';
			if (ar != null && t.position != null) {
				var d = Number(t.position) - ar;
				if (d === 0) dist = 'Nu!';
				else if (d === 1) dist = 'over 1';
				else if (d > 1 && d <= 5) dist = 'over ' + d;
			}
			html += '<li class="' + (played ? 'is-gespeeld' : '') + '">' +
				'<span class="npo-tick" title="' + (played ? 'gedraaid' : 'nog niet gedraaid') + '">' + (played ? '✓' : '') + '</span>' +
				'<span class="npo-pos">' + esc(maskPos(t.position)) + '</span>' +
				'<span class="npo-track"><strong>' + esc(t.artist) + '</strong> ' + esc(t.title) +
				(t.ambiguous ? ' <em class="npo-muted">dubbelzinnig</em>' : '') +
				(dist ? ' <span class="npo-badge npo-badge--afstand">' + esc(dist) + '</span>' : '') +
				(!spoiler ? airtimeSuffix(t) : '') +
				'</span></li>';
		});
		html += '</ul>';
		html += '<div class="npo-progress"><span style="width:' + Math.round(playedCount / Math.max(1, list.tracks.length) * 100) + '%"></span></div>';
		html += '<p class="npo-muted">' + playedCount + ' van ' + list.tracks.length + ' gedraaid</p>';
		html += '<div class="npo-actions">' +
			'<button type="button" class="npo-btn npo-btn--klein" data-votes-edit>Bewerken</button>' +
			'<button type="button" class="npo-btn npo-btn--klein" data-votes-new>Nieuwe lijst</button>' +
			'<button type="button" class="npo-btn npo-btn--klein npo-btn--rood" data-votes-del>Verwijderen</button>' +
			'<button type="button" class="npo-btn npo-btn--klein" data-votes-refresh>Vernieuwen</button>' +
			'</div>';
		body.innerHTML = html;
		bindVotes(body);
	}
	function bindVotes(body) {
		body.querySelectorAll('[data-votes-tab]').forEach(function (b) {
			b.onclick = function () { activeList.votes = b.getAttribute('data-votes-tab'); renderVotes(); };
		});
		var q = function (sel) { return body.querySelector(sel); };
		if (q('[data-votes-new]')) q('[data-votes-new]').onclick = function () { votesModal(null); };
		if (q('[data-votes-edit]')) q('[data-votes-edit]').onclick = function () {
			var lists = (votesData && votesData.lists) || [];
			var l = lists.filter(function (x) { return x.id === activeList.votes; })[0];
			votesModal(l || null);
		};
		if (q('[data-votes-del]')) q('[data-votes-del]').onclick = function () {
			if (!window.confirm('Deze stemlijst verwijderen?')) return;
			api('votes', { method: 'POST', body: JSON.stringify({ action: 'delete', id: activeList.votes }) }).then(function (d) { votesData = d; activeList.votes = null; renderVotes(); toast('Stemlijst verwijderd'); }).catch(function (e) { toast(e.message); });
		};
		if (q('[data-votes-refresh]')) q('[data-votes-refresh]').onclick = function () { votesData = null; renderVotes(); };
	}
	function votesModal(list) {
		var body = root.querySelector('[data-modal-body]');
		var title = list ? 'Stemlijst bewerken' : 'Nieuwe stemlijst';
		root.querySelector('[data-modal-title]').textContent = title;
		body.innerHTML =
			'<div class="npo-field"><label class="npo-label">Naam</label><input class="npo-input" data-vm-label maxlength="60" value="' + esc(list ? list.label : '') + '"></div>' +
			'<div class="npo-field"><label class="npo-label">Officiële NPO-link (aanbevolen)</label><input class="npo-input" data-vm-url placeholder="https://npo.nl/luister/stem/npo-radio-2-top-2000-2026/inzending/..." value=""></div>' +
			'<div class="npo-field"><label class="npo-label">Of handmatig, een nummer per regel</label><textarea class="npo-input npo-textarea" rows="6" data-vm-lines placeholder="Artiest | Titel"></textarea></div>' +
			'<div class="npo-actions"><button type="button" class="npo-btn npo-btn--rood" data-vm-save>Opslaan</button></div>' +
			'<p class="npo-muted">Maximaal 10 lijsten en 35 nummers per lijst. De officiële lijst wordt uit de NPO-link ingelezen.</p>';
		openModal();
		body.querySelector('[data-vm-save]').onclick = function () {
			var payload = { action: list ? 'update' : 'add', id: list ? list.id : '', label: body.querySelector('[data-vm-label]').value };
			var url = body.querySelector('[data-vm-url]').value.trim();
			var lines = body.querySelector('[data-vm-lines]').value;
			if (url) { payload.mode = 'url'; payload.url = url; }
			else { payload.mode = 'manual'; payload.lines = lines; }
			api('votes', { method: 'POST', body: JSON.stringify(payload) }).then(function (d) {
				votesData = d;
				if (!list && d.lists && d.lists.length) activeList.votes = d.lists[d.lists.length - 1].id;
				closeModal();
				renderVotes();
				toast('Stemlijst opgeslagen');
			}).catch(function (e) { toast(e.message); });
		};
	}

	/* Favorieten */
	function renderFavorites() {
		var body = root.querySelector('[data-body="favorites"]');
		if (!state.logged_in) { body.innerHTML = '<p class="npo-muted">Log in om favorietenlijsten te beheren.</p>'; return; }
		if (!favData) {
			body.innerHTML = '<p class="npo-muted">Laden…</p>';
			api('favorites').then(function (d) { favData = d; renderFavorites(); }).catch(function () { body.innerHTML = '<p class="npo-muted">Favorieten niet beschikbaar.</p>'; });
			return;
		}
		var lists = favData.lists || [];
		if (!lists.length) {
			body.innerHTML = '<p class="npo-muted">Nog geen favorietenlijst.</p><div class="npo-actions"><button type="button" class="npo-btn npo-btn--rood" data-fav-new>Nieuwe lijst</button></div>';
			bindFavorites(body);
			return;
		}
		var active = activeList.favs && lists.some(function (l) { return l.id === activeList.favs; }) ? activeList.favs : lists[0].id;
		activeList.favs = active;
		var html = '<div class="npo-tabs">';
		lists.forEach(function (l) {
			html += '<button type="button" class="npo-tab' + (l.id === active ? ' is-actief' : '') + '" data-fav-tab="' + esc(l.id) + '">' + esc(l.label) + ' <span class="npo-muted">' + l.items.length + '</span></button>';
		});
		html += '</div>';
		var list = lists.filter(function (l) { return l.id === active; })[0] || lists[0];
		var ar = activeRank();
		var playedCount = 0;
		if (!list.items.length) html += '<p class="npo-muted">Deze lijst is leeg.</p>';
		else {
			html += '<ul class="npo-lijst npo-fav__lijst">';
			list.items.forEach(function (it) {
				var played = ar != null && it.position != null && Number(it.position) > ar;
				if (played) playedCount++;
				html += '<li class="' + (played ? 'is-gespeeld' : '') + '">' +
					'<span class="npo-tick">' + (played ? '✓' : '') + '</span>' +
					'<span class="npo-pos">' + esc(maskPos(it.position)) + '</span>' +
					'<span class="npo-track"><strong>' + esc(it.artist) + '</strong>' + (it.title ? ' ' + esc(it.title) : '') + '</span>' +
					'<button type="button" class="npo-x" data-fav-remove="' + esc(it.artist) + '|' + esc(it.title) + '" aria-label="Verwijderen">×</button></li>';
			});
			html += '</ul>';
			html += '<p class="npo-muted">' + playedCount + ' van ' + list.items.length + ' gedraaid</p>';
		}
		html += '<div class="npo-actions">';
		if (state.now && state.now.playing_music) html += '<button type="button" class="npo-btn npo-btn--klein npo-btn--rood" data-fav-add-now>Nu spelend toevoegen</button>';
		html += '<button type="button" class="npo-btn npo-btn--klein" data-fav-add>Toevoegen</button>' +
			'<button type="button" class="npo-btn npo-btn--klein" data-fav-new>Nieuwe lijst</button>' +
			'<button type="button" class="npo-btn npo-btn--klein" data-fav-rename>Hernoemen</button>' +
			'<button type="button" class="npo-btn npo-btn--klein npo-btn--rood" data-fav-del>Verwijderen</button></div>';
		body.innerHTML = html;
		bindFavorites(body);
	}
	function bindFavorites(body) {
		body.querySelectorAll('[data-fav-tab]').forEach(function (b) {
			b.onclick = function () { activeList.favs = b.getAttribute('data-fav-tab'); renderFavorites(); };
		});
		var q = function (sel) { return body.querySelector(sel); };
		var LISTS = (favData && favData.lists) || [];
		var cur = LISTS.filter(function (l) { return l.id === activeList.favs; })[0];
		var post = function (payload, okMsg) {
			api('favorites', { method: 'POST', body: JSON.stringify(payload) }).then(function (d) {
				favData = d;
				renderFavorites();
				if (okMsg) toast(okMsg);
			}).catch(function (e) { toast(e.message); });
		};
		if (q('[data-fav-add-now]')) q('[data-fav-add-now]').onclick = function () {
			var a = state.now;
			post({ action: 'add', list_id: activeList.favs || '', artist: a.artist, title: a.title }, 'Toegevoegd aan favorieten');
		};
		if (q('[data-fav-add]')) q('[data-fav-add]').onclick = function () {
			root.querySelector('[data-modal-title]').textContent = 'Favoriet toevoegen';
			var mb = root.querySelector('[data-modal-body]');
			mb.innerHTML = '<div class="npo-field"><label class="npo-label">Artiest</label><input class="npo-input" data-fa-artist></div>' +
				'<div class="npo-field"><label class="npo-label">Titel (leeg = hele artiest)</label><input class="npo-input" data-fa-title></div>' +
				'<div class="npo-actions"><button type="button" class="npo-btn npo-btn--rood" data-fa-save>Opslaan</button></div>';
			openModal();
			mb.querySelector('[data-fa-save]').onclick = function () {
				var artist = mb.querySelector('[data-fa-artist]').value.trim();
				var title = mb.querySelector('[data-fa-title]').value.trim();
				if (!artist) { toast('Vul een artiest in.'); return; }
				closeModal();
				post({ action: 'add', list_id: activeList.favs || '', artist: artist, title: title }, 'Toegevoegd');
			};
		};
		if (q('[data-fav-new]')) q('[data-fav-new]').onclick = function () {
			root.querySelector('[data-modal-title]').textContent = 'Nieuwe favorietenlijst';
			var mb = root.querySelector('[data-modal-body]');
			mb.innerHTML = '<div class="npo-field"><label class="npo-label">Naam</label><input class="npo-input" data-fl-label maxlength="60"></div>' +
				'<div class="npo-actions"><button type="button" class="npo-btn npo-btn--rood" data-fl-save>Opslaan</button></div>';
			openModal();
			mb.querySelector('[data-fl-save]').onclick = function () {
				var label = mb.querySelector('[data-fl-label]').value.trim();
				if (!label) { toast('Vul een naam in.'); return; }
				closeModal();
				api('favorites', { method: 'POST', body: JSON.stringify({ action: 'create', label: label }) }).then(function (d) {
					favData = d; activeList.favs = d.lists[d.lists.length - 1].id; renderFavorites(); toast('Lijst aangemaakt');
				}).catch(function (e) { toast(e.message); });
			};
		};
		if (q('[data-fav-rename]') && cur) q('[data-fav-rename]').onclick = function () {
			var nieuw = window.prompt('Nieuwe naam voor ' + cur.label, cur.label);
			if (!nieuw) return;
			post({ action: 'rename', list_id: cur.id, label: nieuw }, 'Hernoemd');
		};
		if (q('[data-fav-del]') && cur) q('[data-fav-del]').onclick = function () {
			if (!window.confirm('Lijst ' + cur.label + ' verwijderen?')) return;
			activeList.favs = null;
			post({ action: 'delete', list_id: cur.id }, 'Lijst verwijderd');
		};
		body.querySelectorAll('[data-fav-remove]').forEach(function (b) {
			b.onclick = function () {
				var parts = b.getAttribute('data-fav-remove').split('|');
				post({ action: 'remove', list_id: activeList.favs, artist: parts[0], title: parts.slice(1).join('|') });
			};
		});
	}
	function addFavorite(artist, title) {
		if (!state.logged_in) { toast('Log in om favorieten toe te voegen.'); return; }
		api('favorites', { method: 'POST', body: JSON.stringify({ action: 'add', list_id: '', artist: artist, title: title }) }).then(function (d) {
			favData = d;
			renderFavorites();
			toast('Toegevoegd aan favorieten');
		}).catch(function (e) { toast(e.message); });
	}

	/* Ranglijst zoeken */
	function renderRanking() {
		var body = root.querySelector('[data-body="ranking"]');
		var html = '<div class="npo-search"><input type="search" class="npo-input" placeholder="Artiest, titel of #nummer" data-rank-q value="' + esc(ranking.q) + '">' +
			'<button type="button" class="npo-btn npo-btn--rood" data-rank-go>Zoek</button></div>' +
			'<div class="npo-rankuit" data-rank-uit><p class="npo-muted">Laden…</p></div>';
		body.innerHTML = html;
		var q = body.querySelector('[data-rank-q]');
		var go = body.querySelector('[data-rank-go]');
		var run = function () {
			ranking.q = q.value.trim();
			ranking.offset = 0;
			loadRanking();
		};
		go.onclick = run;
		q.onkeydown = function (e) { if (e.key === 'Enter') { e.preventDefault(); run(); } };
		loadRanking();
	}
	function loadRanking() {
		var body = root.querySelector('[data-body="ranking"]');
		if (!body) return;
		loaded.ranking = true;
		var out = body.querySelector('[data-rank-uit]');
		api('ranking?q=' + encodeURIComponent(ranking.q) + '&offset=' + ranking.offset).then(function (data) {
			var html = '';
			if (!data.total) {
				out.innerHTML = '<p class="npo-muted">Geen resultaten.</p>';
				return;
			}
			html += '<div class="npo-pager"><button type="button" class="npo-btn npo-btn--klein" data-rank-prev ' + (data.offset <= 0 ? 'disabled' : '') + '>Vorige</button>' +
				'<span class="npo-muted">' + (data.offset + 1) + ' - ' + Math.min(data.total, data.offset + 50) + ' van ' + data.total + '</span>' +
				'<button type="button" class="npo-btn npo-btn--klein" data-rank-next ' + (data.offset + 50 >= data.total ? 'disabled' : '') + '>Volgende</button></div>';
			html += '<ul class="npo-lijst npo-ranklijst">';
			data.tracks.forEach(function (t) {
				html += '<li data-rank-row="' + t.position + '">' +
					'<span class="npo-pos">' + esc(maskPos(t.position)) + '</span>' +
					'<span class="npo-track"><strong>' + esc(t.artist) + '</strong> ' + esc(t.title) +
					(!spoiler ? airtimeSuffix(t) : '') +
					(!spoiler ? ' ' + badgeHtml(t) : '') +
					'</span>' +
					'<span class="npo-rowact">' +
					(state.logged_in ? '<button type="button" class="npo-x npo-favbtn" title="Favoriet" data-rank-fav="' + esc(t.artist) + '|' + esc(t.title) + '">+</button>' : '') +
					'<button type="button" class="npo-x" title="Details" data-rank-open="' + t.position + '">›</button></span>' +
					'</li>';
			});
			html += '</ul>';
			out.innerHTML = html;
			body.querySelectorAll('[data-rank-open]').forEach(function (b) {
				b.onclick = function (e) { e.stopPropagation(); openTrack(b.getAttribute('data-rank-open')); };
			});
			out.querySelectorAll('[data-rank-row]').forEach(function (li) {
				li.onclick = function () { openTrack(li.getAttribute('data-rank-row')); };
			});
			out.querySelectorAll('[data-rank-fav]').forEach(function (b) {
				b.onclick = function (e) {
					e.stopPropagation();
					var p = b.getAttribute('data-rank-fav').split('|');
					addFavorite(p[0], p.slice(1).join('|'));
				};
			});
			var prev = out.querySelector('[data-rank-prev]');
			var next = out.querySelector('[data-rank-next]');
			if (prev) prev.onclick = function () { ranking.offset = Math.max(0, ranking.offset - 50); loadRanking(); };
			if (next) next.onclick = function () { ranking.offset += 50; loadRanking(); };
		}).catch(function () { out.innerHTML = '<p class="npo-muted">Zoeken mislukt.</p>'; });
	}

	function openTrack(position) {
		root.querySelector('[data-modal-title]').textContent = 'Notering';
		var mb = root.querySelector('[data-modal-body]');
		mb.innerHTML = '<p class="npo-muted">Laden…</p>';
		openModal();
		api('track/' + encodeURIComponent(position)).then(function (t) {
			var html = '<div class="npo-detail">';
			html += '<div class="npo-badge npo-badge--pos">' + esc(maskPos(t.position)) + '</div>';
			html += '<h4>' + esc(t.artist) + ' - ' + esc(t.title) + '</h4>';
			if (t.release_year) html += '<p class="npo-muted">Jaar: ' + esc(t.release_year) + '</p>';
			if (!spoiler && t.airtime_source === 'official' && airtimeRange(t)) html += '<p class="npo-muted">Uitzendblok: ' + esc(airtimeRange(t)) + '</p>';
			else if (t.estimated_time && !spoiler) html += '<p class="npo-muted">Verwachte tijd: ca. ' + esc(fmtTime(t.estimated_time)) + '</p>';
			if (!spoiler) {
				html += '<p><button type="button" class="npo-btn npo-btn--klein" data-tr-artist>' + esc(t.artist) + ' in cijfers</button>' +
					(state.logged_in ? ' <button type="button" class="npo-btn npo-btn--klein npo-btn--rood" data-tr-fav>Favoriet</button>' : '') + '</p>';
				if (t.previous_position != null) html += '<p class="npo-muted">Vorig jaar #' + t.previous_position + ' (' + changeText(t.position_change) + ')</p>';
				if (t.history && t.history.length) {
					html += '<div class="npo-label">Geschiedenis</div><ul class="npo-lijst">';
					t.history.forEach(function (h) {
						html += '<li><span class="npo-jaar">' + h.year + '</span><span class="npo-pos">#' + h.position + '</span></li>';
					});
					html += '</ul>';
				} else {
					html += '<p class="npo-muted">Geen eerdere jaren.</p>';
				}
			} else {
				html += '<p class="npo-muted">Spoiler-vrij: historie verborgen.</p>';
			}
			html += '</div>';
			mb.innerHTML = html;
			var ab = mb.querySelector('[data-tr-artist]');
			if (ab) ab.onclick = function () { openArtist(t.artist); };
			var fb = mb.querySelector('[data-tr-fav]');
			if (fb) fb.onclick = function () { addFavorite(t.artist, t.title); };
		}).catch(function () { mb.innerHTML = '<p class="npo-muted">Notering niet gevonden.</p>'; });
	}

	function openArtist(name) {
		root.querySelector('[data-modal-title]').textContent = 'Artiest';
		var mb = root.querySelector('[data-modal-body]');
		mb.innerHTML = '<p class="npo-muted">Laden…</p>';
		openModal();
		api('artist?artist=' + encodeURIComponent(name)).then(function (a) {
			var html = '<div class="npo-detail">';
			html += '<h4>' + esc(a.artist) + '</h4>';
			html += '<p class="npo-muted">' + a.total + ' noteringen over ' + a.years.length + ' jaargangen' + (a.best ? ' · beste #' + a.best.position + ' in ' + a.best.year : '') + '</p>';
			html += '<div class="npo-bars">';
			var max = Math.max.apply(null, a.years.map(function (y) { return y.count; }).concat([1]));
			a.years.forEach(function (y) {
				html += '<div class="npo-balkrij"><span class="npo-balkjaar">' + y.year + '</span>' +
					'<span class="npo-balk"><span style="width:' + (y.count / max * 100) + '%"></span></span>' +
					'<span class="npo-balkwaarde">' + y.count + '</span></div>';
			});
			html += '</div>';
			html += '<div class="npo-label">Nummers</div><ul class="npo-lijst">';
			a.tracks.forEach(function (t) {
				html += '<li><span class="npo-pos">#' + t.best_position + '</span><span class="npo-track"><strong>' + esc(t.title) + '</strong>' +
					' <span class="npo-muted">' + t.count + '× · best ' + t.best_year + '</span></span></li>';
			});
			html += '</ul></div>';
			mb.innerHTML = html;
		}).catch(function () { mb.innerHTML = '<p class="npo-muted">Artiest niet gevonden.</p>'; });
	}

	/* Insights */
	function renderInsights() {
		var body = root.querySelector('[data-body="insights"]');
		body.innerHTML = '<div class="npo-ins"><p class="npo-muted">Laden…</p></div>';
		loadInsights();
	}
	function loadInsights() {
		var body = root.querySelector('[data-body="insights"]');
		if (!body) return;
		loaded.insights = true;
		var url = 'insights' + (insights.year ? '?year=' + insights.year : '');
		api(url).then(function (d) {
			insights.year = d.year;
			var tabs = [['artiesten', 'Artiesten'], ['decennia', 'Decennium'], ['stijgers', 'Stijgers'], ['dalers', 'Dalers'], ['nieuw', 'Nieuw'], ['weg', 'Verdwenen']];
			var html = '<div class="npo-ins__top"><select class="npo-input npo-select" data-ins-year>';
			(d.editions || []).slice().sort(function (a, b) { return b - a; }).forEach(function (j) {
				html += '<option value="' + j + '"' + (Number(j) === Number(d.year) ? ' selected' : '') + '>' + j + '</option>';
			});
			html += '</select><span class="npo-muted">' + Number(d.total) + ' noteringen · ' + Number(d.artist_count) + ' unieke artiesten</span></div>';
			html += '<div class="npo-tabs">';
			tabs.forEach(function (t) {
				html += '<button type="button" class="npo-tab' + (t[0] === insights.tab ? ' is-actief' : '') + '" data-ins-tab="' + t[0] + '">' + t[1] + '</button>';
			});
			html += '</div><div class="npo-ins__body">';
			if (insights.tab === 'artiesten') {
				var max = 1;
				(d.top_artists || []).forEach(function (a) { if (a.count > max) max = a.count; });
				html += '<div class="npo-bars">';
				(d.top_artists || []).forEach(function (a) {
					html += '<div class="npo-balkrij npo-balkrij--klik" data-ins-artist="' + esc(a.artist) + '"><span class="npo-balkjaar npo-balkjaar--breed">' + esc(a.artist) + '</span>' +
						'<span class="npo-balk"><span style="width:' + (a.count / max * 100) + '%"></span></span>' +
						'<span class="npo-balkwaarde">' + a.count + '</span></div>';
				});
				html += '</div>';
			} else if (insights.tab === 'decennia') {
				var maxd = 1;
				(d.decades || []).forEach(function (x) { if (x.count > maxd) maxd = x.count; });
				html += '<div class="npo-bars">';
				(d.decades || []).forEach(function (x) {
					html += '<div class="npo-balkrij"><span class="npo-balkjaar">' + x.decade + 's</span>' +
						'<span class="npo-balk"><span style="width:' + (x.count / maxd * 100) + '%"></span></span>' +
						'<span class="npo-balkwaarde">' + x.count + '</span></div>';
				});
				html += '</div>';
				if (d.unknown_release_year) html += '<p class="npo-muted">' + d.unknown_release_year + ' noteringen zonder geldig jaartal.</p>';
			} else if (insights.tab === 'stijgers' || insights.tab === 'dalers') {
				var rows = insights.tab === 'stijgers' ? (d.rises || []) : (d.falls || []);
				if (!d.previous_available) html += '<p class="npo-muted">Geen vorige jaargang beschikbaar.</p>';
				else if (!rows.length) html += '<p class="npo-muted">Geen wijzigingen.</p>';
				else {
					html += '<ul class="npo-lijst">';
					rows.forEach(function (r) {
						html += '<li><span class="npo-pos">#' + r.position + '</span><span class="npo-track"><strong>' + esc(r.artist) + '</strong> ' + esc(r.title) +
							' <span class="npo-badge">' + changeText(r.change) + '</span></span></li>';
					});
					html += '</ul>';
				}
			} else if (insights.tab === 'nieuw' || insights.tab === 'weg') {
				var lijst = insights.tab === 'nieuw' ? (d.incoming || []) : (d.removed || []);
				var aantal = insights.tab === 'nieuw' ? d.new_entries : d.removed_entries;
				if (aantal == null) html += '<p class="npo-muted">Geen vorige jaargang beschikbaar.</p>';
				else {
					html += '<p class="npo-muted">' + aantal + ' nummers ' + (insights.tab === 'nieuw' ? 'nieuw in de lijst' : 'verdwenen uit de lijst') + '.</p><ul class="npo-lijst">';
					lijst.slice(0, 100).forEach(function (r) {
						html += '<li><span class="npo-pos">#' + r.position + '</span><span class="npo-track"><strong>' + esc(r.artist) + '</strong> ' + esc(r.title) + '</span></li>';
					});
					html += '</ul>';
				}
			}
			html += '</div>';
			if (d.previous_available && d.ambiguous_current != null) {
				html += '<p class="npo-muted">Dubbelzinnige koppelingen: ' + d.ambiguous_current + ' nu, ' + d.ambiguous_previous + ' vorig jaar.</p>';
			}
			body.innerHTML = html;
			var sel = body.querySelector('[data-ins-year]');
			if (sel) sel.onchange = function () { insights.year = Number(sel.value); loadInsights(); };
			body.querySelectorAll('[data-ins-tab]').forEach(function (b) {
				b.onclick = function () { insights.tab = b.getAttribute('data-ins-tab'); loadInsights(); };
			});
			body.querySelectorAll('[data-ins-artist]').forEach(function (b) {
				b.onclick = function () { openArtist(b.getAttribute('data-ins-artist')); };
			});
		}).catch(function () { body.innerHTML = '<p class="npo-muted">Inzichten niet beschikbaar.</p>'; });
	}

	/* ------------------------------------------------------------------
	 * Indeling bewerken
	 * --------------------------------------------------------------- */
	function openLayout() {
		var isFull = isTv();
		root.querySelector('[data-modal-title]').textContent = isFull ? 'Indeling volledig scherm' : 'Indeling';
		var mb = root.querySelector('[data-modal-body]');
		var hidden = layout.hidden.slice();
		var order = layout.order.slice();
		var html = '';
		if (isFull) {
			var opts = function (map, cur) {
				return Object.keys(map).map(function (k) {
					return '<option value="' + k + '"' + (k === cur ? ' selected' : '') + '>' + esc(map[k]) + '</option>';
				}).join('');
			};
			html += '<p class="npo-muted">Geldt voor volledig scherm. De gewone en mobiele indeling blijven apart.</p>' +
				'<div class="npo-tvinst">' +
				'<label class="npo-label">Voorinstelling<select class="npo-input" data-tvpreset>' + opts({ standard: 'Standaard', queue: 'Lange speellijst', artwork: 'Albumhoes centraal', compact: 'Compact overzicht' }, layout.preset || 'standard') + '</select></label>' +
				'<label class="npo-label">Hoesgrootte<select class="npo-input" data-tvcover>' + opts({ normal: 'Normaal', large: 'Groot', xl: 'Extra groot' }, layout.cover || 'large') + '</select></label>' +
				'<label class="npo-label">Tekstgrootte<select class="npo-input" data-tvfont>' + opts({ auto: 'Automatisch', normal: 'Normaal', large: 'Groot' }, layout.font || 'auto') + '</select></label>' +
				'<label class="npo-check"><input type="checkbox" data-tvheader ' + (layout.header ? 'checked' : '') + '> Bovenbalk tonen</label>' +
				'<label class="npo-check"><input type="checkbox" data-tvnextauto ' + (layout.nextAuto ? 'checked' : '') + '> Volgende nummers automatisch laten passen</label>' +
				'</div>';
		} else {
			html += '<p class="npo-muted">Geldt voor dit apparaat (' + (profile() === 'mobile' ? 'mobiel' : 'desktop') + ').</p>';
		}
		html += '<p class="npo-muted npo-sleepuitleg">Sleep een kaart of gebruik de pijltjes om te herordenen.</p><ul class="npo-layoutlijst">';
		order.forEach(function (id, i) {
			var el = root.querySelector('[data-card="' + id + '"]');
			var name = el ? el.getAttribute('data-name') : id;
			var lock = isFull && id === 'music';
			html += '<li data-lid="' + id + '" draggable="true">' +
				'<label class="npo-check"><input type="checkbox" data-lshow ' + ((lock || hidden.indexOf(id) < 0) ? 'checked' : '') + (lock ? ' disabled' : '') + '> ' + esc(name) + '</label>' +
				'<span class="npo-layoutbtns"><button type="button" class="npo-btn npo-btn--klein" data-lup ' + (i === 0 ? 'disabled' : '') + '>↑</button>' +
				'<button type="button" class="npo-btn npo-btn--klein" data-ldown ' + (i === order.length - 1 ? 'disabled' : '') + '>↓</button></span></li>';
		});
		html += '</ul>';
		html += '<div class="npo-fieldrow"><label class="npo-label">Volgende nummers (1-50)<input class="npo-input npo-input--nummer" type="number" min="1" max="50" value="' + layout.next + '" data-lnext></label>' +
			'<label class="npo-label">Recent afgespeeld (1-50)<input class="npo-input npo-input--nummer" type="number" min="1" max="50" value="' + layout.recent + '" data-lrecent></label></div>';
		if (state && state.can_edit && state.test && state.test.available) {
			html += '<div class="npo-field"><label class="npo-check"><input type="checkbox" data-ltest ' + (state.test.active ? 'checked' : '') + '> Testmodus (vaste testwaarden tot de uitzending begint)</label></div>';
		}
		html += '<div class="npo-actions"><button type="button" class="npo-btn npo-btn--rood" data-lsave>Opslaan</button>' +
			'<button type="button" class="npo-btn" data-lrestore>Herstellen</button>' +
			'<button type="button" class="npo-btn" data-lexport>Exporteren</button>' +
			'<button type="button" class="npo-btn" data-limport>Importeren</button></div>' +
			'<textarea class="npo-input npo-textarea" rows="4" data-ljson placeholder="Plak hier eerder geëxporteerde JSON en klik Importeren."></textarea>';
		mb.innerHTML = html;
		openModal();

		var ul = mb.querySelector('.npo-layoutlijst');
		var read = function () {
			var ids = [];
			ul.querySelectorAll('[data-lid]').forEach(function (li) { ids.push(li.getAttribute('data-lid')); });
			return ids;
		};
		var rebind = function () {
			var ids = read();
			ul.querySelectorAll('[data-lid]').forEach(function (li, i) {
				li.querySelector('[data-lup]').disabled = i === 0;
				li.querySelector('[data-ldown]').disabled = i === ids.length - 1;
				li.querySelector('[data-lup]').onclick = function () { if (i > 0) { ul.insertBefore(li, ul.children[i - 1]); rebind(); } };
				li.querySelector('[data-ldown]').onclick = function () { if (i < ids.length - 1) { ul.insertBefore(ul.children[i + 1], li); rebind(); } };
			});
		};
		var dragEl = null;
		ul.addEventListener('dragstart', function (e) {
			var li = e.target.closest ? e.target.closest('[data-lid]') : null;
			if (!li || (e.target.closest && e.target.closest('input,button'))) { e.preventDefault(); return; }
			dragEl = li;
			li.classList.add('is-sleep');
			if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; try { e.dataTransfer.setData('text/plain', li.getAttribute('data-lid')); } catch (er) {} }
		});
		ul.addEventListener('dragover', function (e) {
			if (!dragEl) return;
			e.preventDefault();
			var target = e.target.closest ? e.target.closest('[data-lid]') : null;
			if (!target || target === dragEl) return;
			var rect = target.getBoundingClientRect();
			ul.insertBefore(dragEl, e.clientY < rect.top + rect.height / 2 ? target : target.nextSibling);
		});
		ul.addEventListener('dragend', function () {
			if (dragEl) dragEl.classList.remove('is-sleep');
			dragEl = null;
			rebind();
		});
		rebind();
		order = read();

		var presetSel = mb.querySelector('[data-tvpreset]');
		if (presetSel) presetSel.onchange = function () {
			layout = tvDefaults(presetSel.value);
			saveLayout();
			applyLayout();
			openLayout();
			loadState();
			toast('Voorinstelling gekozen');
		};

		var testBox = mb.querySelector('[data-ltest]');
		if (testBox) testBox.onchange = function () {
			api('test', { method: 'POST', body: JSON.stringify({ on: testBox.checked }) }).then(function () {
				loaded.planning = false; loaded.ranking = false; loaded.insights = false; loaded.timeline = false;
				return loadState();
			}).then(function () { toast(testBox.checked ? 'Testmodus aan' : 'Testmodus uit'); }).catch(function (e) { toast(e.message); });
		};
		mb.querySelector('[data-lsave]').onclick = function () {
			var ids = read();
			var hiddenNow = [];
			ul.querySelectorAll('[data-lid]').forEach(function (li) {
				if (!li.querySelector('[data-lshow]').checked) hiddenNow.push(li.getAttribute('data-lid'));
			});
			if (isFull) {
				var preset = presetSel ? presetSel.value : 'standard';
				var base = tvDefaults(preset);
				hiddenNow = hiddenNow.filter(function (id) { return id !== 'music'; });
				layout = {
					order: ids,
					hidden: hiddenNow,
					compact: false,
					next: Math.max(1, Math.min(50, Number(mb.querySelector('[data-lnext]').value) || 5)),
					recent: Math.max(1, Math.min(50, Number(mb.querySelector('[data-lrecent]').value) || 3)),
					preset: preset,
					cover: mb.querySelector('[data-tvcover]').value,
					font: mb.querySelector('[data-tvfont]').value,
					header: mb.querySelector('[data-tvheader]').checked,
					nextAuto: mb.querySelector('[data-tvnextauto]').checked,
					customOrder: ids.join(',') !== base.order.join(',')
				};
			} else {
				layout = {
					order: ids,
					hidden: hiddenNow,
					compact: layout.compact,
					next: Math.max(1, Math.min(50, Number(mb.querySelector('[data-lnext]').value) || 5)),
					recent: Math.max(1, Math.min(50, Number(mb.querySelector('[data-lrecent]').value) || 4))
				};
			}
			saveLayout();
			applyLayout();
			loaded.planning = false; loaded.ranking = false; loaded.insights = false; loaded.timeline = false;
			closeModal();
			loadState();
			toast('Indeling opgeslagen');
		};
		mb.querySelector('[data-lrestore]').onclick = function () {
			layout = isFull ? tvDefaults('standard') : JSON.parse(JSON.stringify(DEFAULTS));
			saveLayout();
			applyLayout();
			closeModal();
			loadState();
			toast('Indeling hersteld');
		};
		mb.querySelector('[data-lexport]').onclick = function () {
			mb.querySelector('[data-ljson]').value = JSON.stringify(layout, null, 2);
			mb.querySelector('[data-ljson]').select();
			toast('JSON staat in het vak, kopieer het.');
		};
		mb.querySelector('[data-limport]').onclick = function () {
			try {
				var obj = JSON.parse(mb.querySelector('[data-ljson]').value);
				if (!obj || !Array.isArray(obj.order)) throw new Error('ongeldig');
				if (isFull) {
					layout = validateFullscreen(obj);
				} else {
					layout = JSON.parse(JSON.stringify(DEFAULTS));
					var known = obj.order.filter(function (id) { return CARD_IDS.indexOf(id) >= 0; });
					CARD_IDS.forEach(function (id) { if (known.indexOf(id) < 0) known.push(id); });
					layout.order = known;
					layout.hidden = Array.isArray(obj.hidden) ? obj.hidden : [];
					layout.compact = !!obj.compact;
					layout.next = Math.max(1, Math.min(50, Number(obj.next) || DEFAULTS.next));
					layout.recent = Math.max(1, Math.min(50, Number(obj.recent) || DEFAULTS.recent));
				}
				saveLayout();
				applyLayout();
				closeModal();
				loadState();
				toast('Indeling geïmporteerd');
			} catch (e) { toast('Ongeldige JSON'); }
		};
	}

	/* ------------------------------------------------------------------
	 * Modal en hulpmiddelen
	 * --------------------------------------------------------------- */
	function openModal() {
		var m = root.querySelector('[data-modal]');
		m.hidden = false;
		root.classList.add('heeft-modal');
	}
	function closeModal() {
		var m = root.querySelector('[data-modal]');
		m.hidden = true;
		root.classList.remove('heeft-modal');
	}

	function toggleSpoiler() {
		spoiler = !spoiler;
		try { localStorage.setItem('npo-top2000.spoiler.v1', String(spoiler)); } catch (e) {}
		applyLayout();
		if (state) renderAll();
		toast(spoiler ? 'Spoiler-vrij aan' : 'Spoiler-vrij uit');
	}

	function reloadActiveLayout() {
		layout = loadLayout();
		applyLayout();
		if (state) renderAll();
		loadState();
	}
	function toggleTv() {
		var on = root.classList.toggle('tv-mode');
		try {
			if (on && root.requestFullscreen) root.requestFullscreen();
			if (!on && document.fullscreenElement && document.exitFullscreen) document.exitFullscreen();
		} catch (e) {}
		reloadActiveLayout();
		toast(on ? 'Volledig scherm' : 'Volledig scherm uit');
	}
	document.addEventListener('fullscreenchange', function () {
		if (!document.fullscreenElement && root.classList.contains('tv-mode')) {
			root.classList.remove('tv-mode');
			reloadActiveLayout();
		}
	});
	window.addEventListener('resize', function () {
		if (isTv()) window.requestAnimationFrame(fitTracks);
	});

	function festive() {
		if (!state || !state.lifecycle) return;
		var d = new Date(nowMs());
		var m = d.getMonth() + 1;
		var day = d.getDate();
		var theme = '';
		if (m === 12 && (day === 25 || day === 26)) theme = 'kerst';
		else if (m === 12 && day === 31) theme = 'oudjaar';
		else if (m === 1 && day === 1) theme = 'nieuwjaar';
		root.classList.remove('feest-kerst', 'feest-oudjaar', 'feest-nieuwjaar');
		if (theme) root.classList.add('feest-' + theme);
	}

	/* ------------------------------------------------------------------
	 * Laden en renderen
	 * --------------------------------------------------------------- */
	function renderAll() {
		if (!state) return;
		var phaseChip = root.querySelector('[data-chip="phase"]');
		if (phaseChip) phaseChip.textContent = state.phase === 'countdown' ? 'COUNTDOWN' : (state.phase === 'live' ? 'LIVE' : 'AFGELOPEN');
		var yearChip = root.querySelector('[data-chip="year"]');
		if (yearChip) yearChip.textContent = 'Lijst ' + state.year;
		var modeChip = root.querySelector('[data-chip="mode"]');
		if (modeChip) modeChip.hidden = !state.test.active;
		var upd = root.querySelector('[data-updated]');
		if (upd) upd.textContent = 'Bijgewerkt ' + fmtTime(new Date().toISOString());

		if (visible('music')) renderMusic();
		renderTicker();
		if (visible('program')) renderProgram();
		if (visible('countdown')) renderCountdown();
		if (visible('tracks')) renderTracks();
		if (visible('recent')) renderRecent();
		if (visible('progress')) renderProgress();
		if (visible('monitor')) renderMonitor();
		if (visible('timeline')) renderTimeline();
		if (visible('votes')) renderVotes();
		if (visible('favorites')) renderFavorites();
		lazyIds.forEach(function (id) { if (visible(id) && !loaded[id]) lazyMap[id](); });
		tickClock();
		festive();
		if (isTv()) window.requestAnimationFrame(fitTracks);
	}

	var lazyMap = { planning: renderPlanning, ranking: renderRanking, insights: renderInsights };
	var lazyIds = Object.keys(lazyMap);
	var lazyObs = null;
	if ('IntersectionObserver' in window) {
		lazyObs = new IntersectionObserver(function (entries) {
			entries.forEach(function (en) {
				if (!en.isIntersecting) return;
				var id = en.target.getAttribute('data-card');
				if (id && visible(id) && !loaded[id] && lazyMap[id]) lazyMap[id]();
			});
		}, { rootMargin: '240px' });
	}
	function lazyObserve() {
		lazyIds.forEach(function (id) {
			if (loaded[id]) return;
			var card = root.querySelector('[data-card="' + id + '"]');
			if (!card) return;
			if (lazyObs) lazyObs.observe(card);
			else if (visible(id)) lazyMap[id]();
		});
	}

	function loadState() {
		var url = 'state?next=' + (layout.nextAuto ? 50 : layout.next) + '&recent=' + layout.recent;
		return api(url).then(function (s) {
			state = s;
			stateAt = Date.now();
			clockOffset = (Number(s.lifecycle.server_ts) * 1000) - Date.now();
			renderAll();
		}).catch(function (e) {
			window.__npoErr = (e && (e.stack || e.message)) || String(e);
			var foot = root.querySelector('[data-updated]');
			if (foot) foot.textContent = 'Geen verbinding met de server';
		});
	}

	/* Navigatie in de app */
	root.addEventListener('click', function (e) {
		var t = e.target.closest ? e.target.closest('[data-tool],[data-act],[data-modal-close],[data-modal]') : null;
		if (!t) return;
		if (t.hasAttribute('data-tool')) {
			var tool = t.getAttribute('data-tool');
			if (tool === 'spoiler') toggleSpoiler();
			else if (tool === 'compact') { layout.compact = !layout.compact; saveLayout(); applyLayout(); }
			else if (tool === 'tv') toggleTv();
			else if (tool === 'layout') openLayout();
			else if (tool === 'refresh') { votesData = null; favData = null; loaded.planning = false; loaded.ranking = false; loaded.insights = false; loaded.timeline = false; timelineOffset = 0; loadState(); toast('Vernieuwen…'); }
			return;
		}
		if (t.hasAttribute('data-act')) {
			var act = t.getAttribute('data-act');
			if (act === 'play') { player().play().catch(function () { toast('Stream niet bereikbaar'); }); }
			else if (act === 'stop') { player().pause(); }
			return;
		}
		if (t.hasAttribute('data-modal-close') || t.getAttribute('data-modal') !== null) {
			if (t.getAttribute('data-modal') === '' && e.target !== t && !t.hasAttribute('data-modal-close')) return;
			closeModal();
		}
	});
	root.addEventListener('input', function (e) {
		var t = e.target;
		if (!t || !t.matches || !t.matches('[data-act="volume"]')) return;
		volume = Math.max(0, Math.min(1, Number(t.value) / 100));
		player().volume = volume;
		try { localStorage.setItem('npo-top2000.volume.v1', String(Math.round(volume * 100))); } catch (err) {}
	});
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') {
			if (!root.querySelector('[data-modal]').hidden) closeModal();
			else if (root.classList.contains('tv-mode')) toggleTv();
		}
	});
	window.addEventListener('resize', function () {
		var p = profile();
		if (root._prof !== p) {
			root._prof = p;
			layout = loadLayout();
			applyLayout();
			loadState();
		}
	});
	document.addEventListener('visibilitychange', function () {
		if (!document.hidden) loadState();
	});

	applyLayout();
	root._prof = profile();
	loadState();
	setInterval(function () {
		if (document.hidden) return;
		if (Date.now() - stateAt >= 15000) loadState();
	}, 15000);
	setInterval(tickClock, 1000);
})();
