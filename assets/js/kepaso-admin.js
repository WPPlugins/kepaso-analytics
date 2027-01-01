/**
 * Kepaso Analytics - Admin Dashboard & UI Script
 *
 * Renders KPIs, Bar/Line/Area SVG Performance Trend charts, 176-Country World Map,
 * coarse device & OS breakdown bars, referral URLs, full & custom date ranges,
 * copy buttons, and WP Media Picker.
 *
 * @package Kepaso_Analytics
 */
(function () {
	'use strict';

	var cfg = window.kepasoAdmin || {};
	var state = {
		placementId: 0,
		range: '7d',
		startDate: '',
		endDate: '',
		mode: (cfg.prefs && cfg.prefs.chart_mode) || 'timeline',
		style: (cfg.prefs && cfg.prefs.chart_style) || 'bar',
		data: cfg.initialData || null
	};

	function esc(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function fmtNum(n) {
		return Number(n || 0).toLocaleString();
	}

	function setActiveButtons() {
		document.querySelectorAll('[data-kp-range]').forEach(function (btn) {
			btn.classList.toggle('is-active', btn.getAttribute('data-kp-range') === state.range);
		});
		document.querySelectorAll('[data-kp-mode]').forEach(function (btn) {
			btn.classList.toggle('is-active', btn.getAttribute('data-kp-mode') === state.mode);
		});
		document.querySelectorAll('[data-kp-style]').forEach(function (btn) {
			btn.classList.toggle('is-active', btn.getAttribute('data-kp-style') === state.style);
		});
	}

	function savePrefs() {
		if (!cfg.restUrl || !cfg.nonce) return;
		fetch(cfg.restUrl + 'admin/prefs', {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			body: JSON.stringify({
				chart_style: state.style,
				chart_mode: state.mode
			})
		}).catch(function () {});
	}

	function renderKpis(kpi) {
		var set = function (key, val) {
			var el = document.querySelector('[data-kpi="' + key + '"]');
			if (el) el.textContent = val;
		};
		set('loads', fmtNum(kpi.loads));
		set('unique_views', fmtNum(kpi.unique_views));
		set('frequency', Number(kpi.frequency || 0).toFixed(2) + 'x freq');
		set('viewable_views', fmtNum(kpi.viewable_views));
		set('viewability_pct', Number(kpi.viewability_pct || 0).toFixed(1) + '% viewability');
		set('valid_clicks', fmtNum(kpi.valid_clicks));
		set('vctr_pct', Number(kpi.vctr_pct || 0).toFixed(2) + '% vCTR');
		set('avg_view_sec', Number(kpi.avg_view_sec || 0).toFixed(1) + 's');
		set('bot_views', fmtNum(kpi.bot_views));
	}

	function renderChart(points) {
		var box = document.getElementById('kp-trend-chart');
		if (!box) return;
		if (!points || !points.length) {
			box.innerHTML = '<p class="kp-muted-note">' + esc((cfg.i18n && cfg.i18n.noData) || 'No data yet.') + '</p>';
			return;
		}

		var w = 960;
		var h = 230;
		var padL = 42;
		var padR = 16;
		var padT = 16;
		var padB = 34;
		var plotW = w - padL - padR;
		var plotH = h - padT - padB;

		var maxVal = 1;
		points.forEach(function (pt) {
			maxVal = Math.max(maxVal, Number(pt.loads || 0), Number(pt.viewable || 0), Number(pt.clicks || 0));
		});

		var svg = '<svg viewBox="0 0 ' + w + ' ' + h + '" width="100%" height="230" xmlns="http://www.w3.org/2000/svg">';
		for (var g = 0; g <= 4; g++) {
			var gy = padT + (plotH * g) / 4;
			var gv = Math.round(maxVal * (1 - g / 4));
			svg += '<line x1="' + padL + '" y1="' + gy + '" x2="' + (w - padR) + '" y2="' + gy + '" stroke="#e2e8f0" stroke-width="1"/>';
			svg += '<text x="' + (padL - 6) + '" y="' + (gy + 4) + '" text-anchor="end" font-size="10" fill="#64748b">' + gv + '</text>';
		}

		var stepX = plotW / Math.max(1, points.length);

		if (state.style === 'bar') {
			var barW = Math.max(2, Math.min(14, (stepX - 4) / 3));
			points.forEach(function (pt, idx) {
				var cx = padL + idx * stepX + stepX / 2;
				var vals = [
					{ v: Number(pt.loads || 0), c: '#001740', dx: -barW - 1 },
					{ v: Number(pt.viewable || 0), c: '#0284c7', dx: 0 },
					{ v: Number(pt.clicks || 0), c: '#059669', dx: barW + 1 }
				];
				vals.forEach(function (item) {
					var bh = (item.v / maxVal) * plotH;
					var by = padT + plotH - bh;
					svg += '<rect x="' + (cx + item.dx - barW / 2).toFixed(1) + '" y="' + by.toFixed(1) + '" width="' + barW.toFixed(1) + '" height="' + Math.max(0, bh).toFixed(1) + '" rx="2" fill="' + item.c + '"><title>' + esc(pt.bucket) + ': ' + item.v + '</title></rect>';
				});
			});
		} else {
			var seriesDefs = [
				{ key: 'loads', color: '#001740', fill: 'rgba(0,23,64,0.12)' },
				{ key: 'viewable', color: '#0284c7', fill: 'rgba(2,132,199,0.14)' },
				{ key: 'clicks', color: '#059669', fill: 'rgba(5,150,105,0.16)' }
			];
			seriesDefs.forEach(function (def) {
				var coords = points.map(function (pt, idx) {
					var x = padL + (points.length === 1 ? plotW / 2 : (idx / (points.length - 1)) * plotW);
					var y = padT + plotH - (Number(pt[def.key] || 0) / maxVal) * plotH;
					return [x, y];
				});
				var d = coords.map(function (c, i) { return (i === 0 ? 'M' : 'L') + c[0].toFixed(1) + ',' + c[1].toFixed(1); }).join(' ');
				if (state.style === 'area' && coords.length > 1) {
					var areaD = d + ' L' + coords[coords.length - 1][0].toFixed(1) + ',' + (padT + plotH) + ' L' + coords[0][0].toFixed(1) + ',' + (padT + plotH) + ' Z';
					svg += '<path d="' + areaD + '" fill="' + def.fill + '"/>';
				}
				svg += '<path d="' + d + '" fill="none" stroke="' + def.color + '" stroke-width="2.2"/>';
			});
		}

		var labelEvery = Math.max(1, Math.ceil(points.length / 8));
		points.forEach(function (pt, idx) {
			if (idx % labelEvery === 0 || idx === points.length - 1) {
				var lx = padL + idx * stepX + stepX / 2;
				var lbl = String(pt.bucket || '').slice(-5);
				svg += '<text x="' + lx.toFixed(1) + '" y="' + (h - 10) + '" text-anchor="middle" font-size="10" fill="#64748b">' + esc(lbl) + '</text>';
			}
		});

		svg += '</svg>';
		box.innerHTML = svg;
	}

	function renderBars(containerId, items) {
		var el = document.getElementById(containerId);
		if (!el) return;
		if (!items || !items.length) {
			el.innerHTML = '<p class="kp-muted-note">' + esc((cfg.i18n && cfg.i18n.noData) || 'No data yet.') + '</p>';
			return;
		}
		var total = items.reduce(function (sum, item) { return sum + Number(item.count || 0); }, 0) || 1;
		el.innerHTML = items.map(function (item) {
			var pct = Math.round((Number(item.count || 0) / total) * 100);
			return '<div class="kp-bar-row">' +
				'<div class="kp-bar-meta"><span>' + esc(item.label) + '</span><span>' + fmtNum(item.count) + ' (' + pct + '%)</span></div>' +
				'<div class="kp-bar-track"><div class="kp-bar-fill" style="width:' + pct + '%"></div></div>' +
				'</div>';
		}).join('');
	}

	function renderReferrers(refs) {
		var wrap = document.getElementById('kp-referrers-wrap');
		if (!wrap) return;
		if (!refs || !refs.length) {
			wrap.innerHTML = '<p class="kp-muted-note">' + esc((cfg.i18n && cfg.i18n.noData) || 'No data yet.') + '</p>';
			return;
		}
		var rows = refs.map(function (r) {
			return '<tr><td><code>' + esc(r.url) + '</code></td><td>' + fmtNum(r.loads) + '</td><td>' + fmtNum(r.viewable) + '</td><td>' + fmtNum(r.clicks) + '</td></tr>';
		}).join('');
		wrap.innerHTML = '<table class="kp-table"><thead><tr><th>Page URL</th><th>Impressions</th><th>Verified Views</th><th>Clicks</th></tr></thead><tbody>' + rows + '</tbody></table>';
	}

	function renderDashboard(data) {
		if (!data) return;
		state.data = data;
		setActiveButtons();
		renderKpis(data.kpi || {});
		renderChart(state.mode === 'hourly' ? (data.hourly || []) : (data.series || []));

		var insightsEl = document.getElementById('kp-insights-list');
		if (insightsEl) {
			insightsEl.innerHTML = (data.insights || []).map(function (line) {
				return '<li>' + esc(line) + '</li>';
			}).join('');
		}

		renderBars('kp-devices-bars', data.devices || []);
		renderBars('kp-os-bars', data.os_groups || []);
		renderReferrers(data.referrers || []);

		if (typeof window.KepasoRenderWorldMap === 'function') {
			window.KepasoRenderWorldMap('kp-world-map', data.countries || []);
		}
	}

	function fetchAnalytics() {
		if (!cfg.restUrl || !cfg.nonce) return;
		var url = cfg.restUrl + 'admin/analytics?placement_id=' + encodeURIComponent(state.placementId) + '&range=' + encodeURIComponent(state.range);
		if (state.range === 'custom' && state.startDate && state.endDate) {
			url += '&start_date=' + encodeURIComponent(state.startDate) + '&end_date=' + encodeURIComponent(state.endDate);
		}
		fetch(url, {
			headers: { 'X-WP-Nonce': cfg.nonce }
		})
			.then(function (r) { return r.json(); })
			.then(function (data) { renderDashboard(data); })
			.catch(function () {});
	}

	function bindCopyButtons() {
		document.querySelectorAll('.kp-copy-btn').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var sel = btn.getAttribute('data-copy-target');
				var target = sel ? document.querySelector(sel) : null;
				if (!target) return;
				var text = target.textContent || '';
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(text).then(function () {
						var prev = btn.textContent;
						btn.textContent = (cfg.i18n && cfg.i18n.copied) || 'Copied!';
						setTimeout(function () { btn.textContent = prev; }, 1600);
					});
				}
			});
		});
	}

	function bindMediaPickers() {
		if (!window.wp || !window.wp.media) return;
		document.querySelectorAll('.kp-media-pick').forEach(function (btn) {
			btn.addEventListener('click', function (e) {
				e.preventDefault();
				var sel = btn.getAttribute('data-target');
				var input = sel ? document.querySelector(sel) : null;
				if (!input) return;
				var frame = window.wp.media({
					title: (cfg.i18n && cfg.i18n.selectBanner) || 'Select Banner Image',
					button: { text: (cfg.i18n && cfg.i18n.useImage) || 'Use This Image' },
					multiple: false
				});
				frame.on('select', function () {
					var att = frame.state().get('selection').first().toJSON();
					if (att && att.url) {
						input.value = att.url;
					}
				});
				frame.open();
			});
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		bindCopyButtons();
		bindMediaPickers();

		if (!cfg.isDashboard) return;

		var selPlacement = document.getElementById('kp-filter-placement');
		if (selPlacement) {
			selPlacement.addEventListener('change', function () {
				state.placementId = Number(selPlacement.value || 0);
				fetchAnalytics();
			});
		}

		document.querySelectorAll('[data-kp-range]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				state.range = btn.getAttribute('data-kp-range') || '7d';
				fetchAnalytics();
			});
		});

		var applyDatesBtn = document.getElementById('kp-apply-dates');
		if (applyDatesBtn) {
			applyDatesBtn.addEventListener('click', function () {
				var sEl = document.getElementById('kp-start-date');
				var eEl = document.getElementById('kp-end-date');
				if (sEl && eEl && sEl.value && eEl.value) {
					state.range = 'custom';
					state.startDate = sEl.value;
					state.endDate = eEl.value;
					fetchAnalytics();
				}
			});
		}

		document.querySelectorAll('[data-kp-mode]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				state.mode = btn.getAttribute('data-kp-mode') || 'timeline';
				setActiveButtons();
				if (state.data) {
					renderChart(state.mode === 'hourly' ? (state.data.hourly || []) : (state.data.series || []));
				}
				savePrefs();
			});
		});

		document.querySelectorAll('[data-kp-style]').forEach(function (btn) {
			btn.addEventListener('click', function () {
				state.style = btn.getAttribute('data-kp-style') || 'bar';
				setActiveButtons();
				if (state.data) {
					renderChart(state.mode === 'hourly' ? (state.data.hourly || []) : (state.data.series || []));
				}
				savePrefs();
			});
		});

		if (state.data) {
			renderDashboard(state.data);
		}
	});
})();
