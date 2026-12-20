/**
 * Gear Engine Triage: quiz engine.
 *
 * Renders a rule-based triage quiz into every `.gear-engine-triage` element.
 * 100% harmonized with Material Design 3 and Fysionett visual identity.
 * All dynamic text is escaped before it is written to the DOM.
 *
 * @package GearEngine
 */
(function (root) {
	'use strict';

	var Rules = root.GearEngineTriageRules;
	var Icons = root.GearEngineTriageIcons;
	if (!Rules || !Icons) {
		return;
	}

	var STORAGE_PREFIX = 'gear_engine_triage_';
	var NONE_IDS = ['ingen', 'none'];

	function esc(value) {
		return String(value === null || value === undefined ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	function safeUrl(url) {
		if (typeof url !== 'string') { return ''; }
		var trimmed = url.trim();
		if (/^https?:\/\//i.test(trimmed)) { return trimmed; }
		if (/^\/[a-zA-Z0-9_\-\.\/?&=%#]*/i.test(trimmed)) { return trimmed; }
		if (/^\?[a-zA-Z0-9_\-\.\/?&=%#]*/i.test(trimmed)) { return trimmed; }
		return '';
	}

	function clone(value) {
		return JSON.parse(JSON.stringify(value));
	}

	function icon(name, size, className) {
		return Icons.get(name, size, className);
	}

	function TriageApp(el, config, region) {
		this.el = el;
		this.config = config;
		this.region = region;
		this.storageKey = STORAGE_PREFIX + region;
		this.answers = clone(config.defaultAnswers || {});
		this.stepIndex = 0;
		this.visibleSteps = [];
		this.disclaimerAccepted = false;
		this.direction = 'none';
		this.busy = false;
		this.timers = [];
		this.savedState = null;
		this.sliderValue = 5;
		this.noteId = '';
		this.activeSheet = null;
		this.snackbar = null;
		this.snackbarTimer = null;
		this.earlyExitFromStep = null;
	}

	TriageApp.prototype.init = function () {
		var self = this;
		this.savedState = this.loadState();
		this.updateVisibleSteps();
		if (this.stepIndex === 0 && this.visibleSteps.length > 0) {
			this.stepIndex = 1;
		}
		this.hideRedundantPageLead();

		this.el.addEventListener('click', function (event) {
			var target = event.target.closest('[data-action]');
			if (target && self.el.contains(target)) {
				self.handleAction(target.getAttribute('data-action'), target, event);
			}
		});
		this.el.addEventListener('input', function (event) {
			if (event.target.matches('input[type="range"]')) {
				self.handleSliderInput(event.target);
			}
		});
		this.el.addEventListener('change', function (event) {
			if (event.target.matches('[data-role="disclaimer"]')) {
				self.disclaimerAccepted = event.target.checked;
				self.direction = 'none';
				self.render();
				var box = self.el.querySelector('[data-role="disclaimer"]');
				if (box) { box.focus(); }
			}
		});
		this.bindSwipe();
		document.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && self.activeSheet) {
				self.activeSheet = null;
				self.render();
			}
		});
		this.render();
	};

	TriageApp.prototype.hideRedundantPageLead = function () {
		// Hide the auto-generated boilerplate paragraph above the triage container and page H1 (since the appbar displays the title)
		var prev = this.el.previousElementSibling;
		if (prev && prev.tagName === 'P' && /Rask,\s*digital\s*vurdering\s*for/i.test(prev.textContent || '')) {
			prev.style.display = 'none';
		}
	};

	/* ---------- State ---------- */

	TriageApp.prototype.loadState = function () {
		try {
			var parsed = JSON.parse(window.localStorage.getItem(this.storageKey));
			if (parsed && parsed.stepIndex > 0 && parsed.answers && typeof parsed.answers === 'object') {
				return parsed;
			}
		} catch (e) {
			// Storage unavailable or corrupt; start fresh.
		}
		return null;
	};

	TriageApp.prototype.saveState = function () {
		try {
			if (this.stepIndex > 0 && this.stepIndex <= this.visibleSteps.length) {
				window.localStorage.setItem(this.storageKey, JSON.stringify({ answers: this.answers, stepIndex: this.stepIndex }));
			}
		} catch (e) {
			// Ignore storage errors.
		}
	};

	TriageApp.prototype.clearState = function () {
		this.savedState = null;
		try {
			window.localStorage.removeItem(this.storageKey);
		} catch (e) {
			// Ignore storage errors.
		}
	};

	/* ---------- Flow ---------- */

	TriageApp.prototype.updateVisibleSteps = function () {
		var answers = this.answers;
		var defaults = this.config.defaultAnswers || {};
		var visibleIds = {};
		this.visibleSteps = (this.config.steps || []).filter(function (step) {
			var show = !step.visibleIf || Rules.matches(step.visibleIf, answers);
			if (show) {
				visibleIds[step.id] = true;
			}
			return show;
		});
		// Clear answers belonging to conditional steps that are no longer visible.
		(this.config.steps || []).forEach(function (step) {
			if (step.visibleIf && !visibleIds[step.id]) {
				if (Object.prototype.hasOwnProperty.call(defaults, step.id)) {
					answers[step.id] = clone(defaults[step.id]);
				} else {
					answers[step.id] = step.type === 'multiple' ? [] : null;
				}
			}
		});
	};

	TriageApp.prototype.phase = function () {
		var n = this.visibleSteps.length;
		if (this.stepIndex === 0) { return 'welcome'; }
		if (this.stepIndex <= n) { return 'step'; }
		if (this.stepIndex === n + 1) { return 'disclaimer'; }
		return 'result';
	};

	TriageApp.prototype.go = function (index, direction) {
		this.stepIndex = Math.max(0, index);
		this.direction = direction;
		this.updateVisibleSteps();
		this.saveState();
		this.render();
		this.scrollIntoView();
	};

	TriageApp.prototype.later = function (fn, ms) {
		this.timers.push(window.setTimeout(fn, ms));
	};

	TriageApp.prototype.clearTimers = function () {
		this.timers.forEach(function (t) { window.clearTimeout(t); });
		this.timers = [];
	};

	TriageApp.prototype.scrollIntoView = function () {
		var rect = this.el.getBoundingClientRect();
		if (rect.top < -30) {
			var targetTop = window.scrollY + rect.top - 24;
			window.scrollTo({ top: Math.max(0, targetTop), behavior: 'smooth' });
		}
	};

	TriageApp.prototype.bindSwipe = function () {
		var self = this;
		var startX = 0;
		var startY = 0;
		this.el.addEventListener('touchstart', function (e) {
			if (e.target.tagName === 'INPUT') { return; }
			startX = e.changedTouches[0].screenX;
			startY = e.changedTouches[0].screenY;
		}, { passive: true });
		this.el.addEventListener('touchend', function (e) {
			if (e.target.tagName === 'INPUT') { return; }
			var dx = e.changedTouches[0].screenX - startX;
			var dy = Math.abs(e.changedTouches[0].screenY - startY);
			if (dx > 60 && dx > dy * 1.5 && self.phase() === 'step' && self.stepIndex > 1 && !self.busy) {
				self.go(self.stepIndex - 1, 'backward');
			}
		}, { passive: true });
	};

	/* ---------- Pain Helpers ---------- */

	TriageApp.prototype.painColor = function (v) {
		if (v <= 3) { return 'var(--ge-green-800, #005236)'; }
		if (v <= 6) { return '#B5770A'; }
		return '#D92D20';
	};

	TriageApp.prototype.painWord = function (v) {
		if (v === 0) { return 'Ingen smerte'; }
		if (v <= 3) { return 'Mild smerte'; }
		if (v <= 6) { return 'Moderat smerte'; }
		if (v <= 8) { return 'Betydelig smerte'; }
		return 'Svært sterk smerte';
	};

	/* ---------- Actions ---------- */

	TriageApp.prototype.handleAction = function (action, target) {
		var step;
		switch (action) {
			case 'start':
				this.clearState();
				this.earlyExitFromStep = null;
				this.answers = clone(this.config.defaultAnswers || {});
				this.go(1, 'forward');
				break;
			case 'dismiss-resume':
				this.clearState();
				this.direction = 'none';
				this.render();
				break;
			case 'resume':
				if (this.savedState) {
					this.answers = Object.assign(clone(this.config.defaultAnswers || {}), this.savedState.answers);
					this.updateVisibleSteps();
					var resumeAt = Math.min(this.savedState.stepIndex, this.visibleSteps.length);
					this.savedState = null;
					this.go(resumeAt, 'forward');
				}
				break;
			case 'back':
				if (!this.busy) {
					if (this.stepIndex > this.visibleSteps.length) {
						if (this.earlyExitFromStep !== null) {
							var exitStep = this.earlyExitFromStep;
							this.earlyExitFromStep = null;
							this.go(exitStep, 'backward');
						} else {
							this.go(this.visibleSteps.length, 'backward');
						}
					} else if (this.stepIndex > 1) {
						this.go(this.stepIndex - 1, 'backward');
					} else {
						var backLink = this.el.querySelector('.gear-engine-triage__back');
						if (backLink && backLink.href) {
							window.location.href = backLink.href;
						}
					}
				}
				break;
			case 'single':
				this.selectSingle(target.getAttribute('data-step'), target.getAttribute('data-option'), target);
				break;
			case 'multi':
				this.toggleMulti(target.getAttribute('data-step'), target.getAttribute('data-option'));
				break;
			case 'next':
				step = this.visibleSteps[this.stepIndex - 1];
				if (step && step.type === 'slider') {
					this.answers[step.id] = this.sliderValue;
				}
				if (!this.busy) { this.advance(); }
				break;
			case 'slider-preset':
				var presetVal = parseInt(target.getAttribute('data-value'), 10);
				if (!isNaN(presetVal)) {
					this.sliderValue = presetVal;
					var sliderEl = this.el.querySelector('input[type="range"]');
					if (sliderEl) {
						sliderEl.value = presetVal;
						this.handleSliderInput(sliderEl);
					}
				}
				break;
			case 'accept':
				if (this.disclaimerAccepted) { this.go(this.stepIndex + 1, 'forward'); }
				break;
			case 'open-share':
				this.activeSheet = 'share';
				this.render();
				break;
			case 'close-sheet':
				this.activeSheet = null;
				this.render();
				break;
			case 'action-print-plan':
				this.activeSheet = null;
				this.render();
				this.printPlan();
				break;
			case 'action-print-note':
				this.activeSheet = null;
				this.render();
				this.printNote();
				break;
			case 'action-copy-summary':
				this.copySummary();
				break;
			case 'toggle-note':
				this.toggleNote();
				break;
			case 'print':
				window.print();
				break;
			case 'print-plan':
				this.printPlan();
				break;
			case 'reset':
				this.reset();
				break;
		}
	};

	TriageApp.prototype.advance = function () {
		var curStep = this.visibleSteps[this.stepIndex - 1];
		var isFlagStep = curStep && (curStep.flags || (curStep.id && curStep.id.toLowerCase().indexOf('flag') !== -1));
		if (isFlagStep && Rules.hasRedFlag && Rules.hasRedFlag(this.config, this.answers)) {
			this.earlyExitFromStep = this.stepIndex;
			this.clearState();
			this.go(this.visibleSteps.length + 2, 'forward');
			return;
		}
		this.earlyExitFromStep = null;
		this.go(this.stepIndex + 1, 'forward');
		if (this.phase() === 'disclaimer') {
			this.clearState();
		}
	};

	TriageApp.prototype.selectSingle = function (stepId, optionId, targetEl) {
		var self = this;
		if (this.busy) { return; }
		this.busy = true;
		this.answers[stepId] = optionId;
		this.saveState();

		// Immediate visual feedback without re-rendering or tearing down the DOM
		if (targetEl) {
			var stage = targetEl.closest('.get-stage') || this.el.querySelector('.get-stage');
			if (stage) {
				stage.querySelectorAll('[data-action="single"]').forEach(function (btn) {
					btn.classList.remove('is-active');
					btn.setAttribute('aria-pressed', 'false');
					var c = btn.querySelector('.ctl');
					if (c) { c.innerHTML = ''; }
				});
				targetEl.classList.add('is-active');
				targetEl.setAttribute('aria-pressed', 'true');
				var ctl = targetEl.querySelector('.ctl');
				if (ctl) { ctl.innerHTML = icon('Check', 14); }
			}
		}

		// Brief pacing (200ms lets the selection register visually without feeling sluggish)
		this.later(function () {
			self.busy = false;
			self.advance();
		}, 200);
	};

	TriageApp.prototype.toggleMulti = function (stepId, optionId) {
		var current = Array.isArray(this.answers[stepId]) ? this.answers[stepId] : [];
		if (NONE_IDS.indexOf(optionId) !== -1) {
			this.answers[stepId] = [optionId];
		} else {
			var withoutNone = current.filter(function (id) { return NONE_IDS.indexOf(id) === -1; });
			this.answers[stepId] = withoutNone.indexOf(optionId) !== -1
				? withoutNone.filter(function (id) { return id !== optionId; })
				: withoutNone.concat(optionId);
		}
		this.updateVisibleSteps();
		this.direction = 'none';
		this.saveState();
		this.render();
	};

	TriageApp.prototype.handleSliderInput = function (input) {
		this.sliderValue = parseInt(input.value, 10) || 0;
		var out = this.el.querySelector('[data-role="slider-value"]');
		if (out) {
			out.textContent = String(this.sliderValue);
			out.style.color = this.painColor(this.sliderValue);
		}
		var word = this.el.querySelector('[data-role="slider-word"]');
		if (word) {
			word.textContent = this.painWord(this.sliderValue);
			word.style.color = this.painColor(this.sliderValue);
		}
		input.style.setProperty('--p', (this.sliderValue * 10) + '%');
		var step = this.visibleSteps[this.stepIndex - 1];
		if (step) {
			this.answers[step.id] = this.sliderValue;
		}
		var presets = this.el.querySelectorAll('[data-action="slider-preset"]');
		var val = this.sliderValue;
		presets.forEach(function (btn) {
			var pVal = parseInt(btn.getAttribute('data-value'), 10);
			if (pVal === val) {
				btn.classList.add('is-active');
			} else {
				btn.classList.remove('is-active');
			}
		});
		var nextBtn = this.el.querySelector('[data-action="next"]');
		if (nextBtn) { nextBtn.removeAttribute('disabled'); }
	};

	TriageApp.prototype.toggleNote = function () {
		var note = this.el.querySelector('[data-role="note"]');
		var toggle = this.el.querySelector('[data-action="toggle-note"]');
		if (!note || !toggle) { return; }
		var isOpen = note.style.display === 'block';
		note.style.display = isOpen ? 'none' : 'block';
		toggle.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
	};

	TriageApp.prototype.showSnackbar = function (text) {
		var self = this;
		if (this.snackbarTimer) {
			window.clearTimeout(this.snackbarTimer);
		}
		this.snackbar = text;
		this.render();
		this.snackbarTimer = window.setTimeout(function () {
			self.snackbar = null;
			self.snackbarTimer = null;
			self.render();
		}, 3000);
	};

	TriageApp.prototype.copySummary = function () {
		var self = this;
		var res = this.getDiagnosis();
		if (!res) { return; }
		var text = 'Fysionett Symptomsjekker: ' + (this.config.title || this.config.label || 'Symptomsjekker') + '\n' +
			'Vurdering: ' + res.title + '\n' +
			'Kategori: ' + res.category + ' (Alvorlighetsgrad: ' + res.severity + ')\n' +
			'Tiltak nå: ' + (res.phase1 || '') + '\n' +
			(res.exercises && res.exercises.length ? '\nAnbefalte tiltak:\n- ' + res.exercises.join('\n- ') : '') + '\n\n' +
			'Kilde: ' + window.location.href;

		this.activeSheet = null;
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(function () {
				self.showSnackbar('Oppsummering kopiert til utklippstavle');
			}).catch(function () {
				self.fallbackCopyText(text);
			});
		} else {
			this.fallbackCopyText(text);
		}
	};

	TriageApp.prototype.fallbackCopyText = function (text) {
		try {
			var area = document.createElement('textarea');
			area.value = text;
			area.style.position = 'fixed';
			area.style.left = '-9999px';
			document.body.appendChild(area);
			area.select();
			document.execCommand('copy');
			document.body.removeChild(area);
			this.showSnackbar('Oppsummering kopiert til utklippstavle');
		} catch (e) {
			this.showSnackbar('Kunne ikke kopiere automatisk');
		}
	};

	TriageApp.prototype.printNote = function () {
		var note = this.el.querySelector('[data-role="note"]');
		if (note) { note.style.display = 'block'; }
		window.print();
	};

	TriageApp.prototype.renderShareSheet = function () {
		if (this.activeSheet !== 'share') { return ''; }
		var res = this.getDiagnosis();
		var isFlagStep = function (s) { return s.flags || (s.id && s.id.toLowerCase().indexOf('flag') !== -1); };
		var redFlagStep = this.visibleSteps.filter(isFlagStep)[0];
		var flagCount = 0;
		if (redFlagStep && this.answers[redFlagStep.id]) {
			var flags = Array.isArray(this.answers[redFlagStep.id]) ? this.answers[redFlagStep.id] : [this.answers[redFlagStep.id]];
			flagCount = flags.filter(function (f) { return NONE_IDS.indexOf(f) === -1; }).length;
		}
		var hidePlan = res && (res.severity === 'Kritisk' || res.severity === 'Høy' || flagCount > 0);
		return '<div class="scrim" data-action="close-sheet"></div>' +
			'<div class="sheet" role="dialog" aria-modal="true" aria-labelledby="get-share-title">' +
			'<div class="grabber"></div>' +
			'<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">' +
			'<h3 class="title-l" id="get-share-title" style="margin:0">Del eller skriv ut</h3>' +
			'<button type="button" class="ibtn tonal sl" data-action="close-sheet" aria-label="Lukk">' + icon('Close', 18) + '</button>' +
			'</div>' +
			'<div class="stack" style="gap:4px">' +
			(hidePlan ? '' :
				'<button type="button" class="opt sl" style="border:0;background:transparent;padding:12px 8px" data-action="action-print-plan">' +
				'<span class="oi">' + icon('Share', 20) + '</span>' +
				'<span class="ot"><b>Skriv ut min plan</b><small>Råd og tiltak, for deg selv</small></span>' +
				'</button>') +
			'<button type="button" class="opt sl" style="border:0;background:transparent;padding:12px 8px" data-action="action-print-note">' +
			'<span class="oi">' + icon('Medical', 20) + '</span>' +
			'<span class="ot"><b>Skriv ut klinisk notat</b><small>Ta med til fysioterapeut eller lege</small></span>' +
			'</button>' +
			'<button type="button" class="opt sl" style="border:0;background:transparent;padding:12px 8px" data-action="action-copy-summary">' +
			'<span class="oi">' + icon('Copy', 20) + '</span>' +
			'<span class="ot"><b>Kopier oppsummering</b><small>Lim inn i melding eller e-post</small></span>' +
			'</button>' +
			'</div></div>';
	};

	TriageApp.prototype.renderSnackbar = function () {
		if (!this.snackbar) { return ''; }
		return '<div class="snack" role="status">' +
			icon('Check', 18) +
			'<span>' + esc(this.snackbar) + '</span>' +
			'</div>';
	};

	TriageApp.prototype.reset = function () {
		this.clearTimers();
		this.busy = false;
		this.answers = clone(this.config.defaultAnswers || {});
		this.disclaimerAccepted = false;
		this.activeSheet = null;
		this.snackbar = null;
		this.noteId = '';
		this.earlyExitFromStep = null;
		this.clearState();
		this.go(1, 'backward');
	};

	/* ---------- Result helpers ---------- */

	TriageApp.prototype.getEvaluation = function () {
		var diagnoses = this.config.diagnoses || {};
		var ev = Rules.evaluate
			? Rules.evaluate(this.config, this.answers)
			: { diagnosis: Rules.resolveDiagnosis(this.config, this.answers), source: 'rule', confidence: 'low', score: 0, matchedCriteria: [], differentials: [] };
		return {
			eval: ev,
			diagnosis: diagnoses[ev.diagnosis] || diagnoses[this.config.defaultDiagnosis] || null
		};
	};

	TriageApp.prototype.getDiagnosis = function () {
		return this.getEvaluation().diagnosis;
	};

	TriageApp.prototype.getClinicalGuidance = function (painVal) {
		var notes = [];
		var duration = this.answers.duration || null;
		if (typeof painVal === 'number' && painVal >= 7) {
			notes.push('Høy smerteintensitet (' + painVal + '/10): Prioriter ro, avlastning og skånsomme bevegelser innenfor smertegrensen de første dagene.');
		} else if (typeof painVal === 'number' && painVal <= 3 && duration !== 'ultra_acute') {
			notes.push('Lav smerteintensitet (' + painVal + '/10): Gode forutsetninger for å komme i gang med gradert opptrening.');
		}
		if (duration === 'ultra_acute') {
			notes.push('Fersk plage (under 2 uker): Unngå brå belastningstopper nå, men hold i gang rolig sirkulasjon – de fleste akutte plager roer seg merkbart i løpet av 1–2 uker.');
		} else if (duration === 'chronic') {
			notes.push('Langvarig plage (over 3 måneder): Systematisk, gradvis styrketrening over 8–12 uker er dokumentert mest effektivt. Vurder gjerne en fysisk vurdering hos fysioterapeut for tilpasset progresjon.');
		}
		return notes;
	};

	TriageApp.prototype.readableAnswer = function (step, value) {
		if (step.type === 'slider') { return value + ' / 10'; }
		if (value === null || value === undefined || (Array.isArray(value) && value.length === 0)) {
			return 'Ikke oppgitt';
		}
		var title = function (id) {
			if (NONE_IDS.indexOf(id) !== -1) { return 'Ingen / Ikke aktuelt'; }
			var opt = (step.options || []).filter(function (o) { return o.id === id; })[0];
			return opt ? opt.title : id;
		};
		if (Array.isArray(value)) {
			var real = value.filter(function (v) { return NONE_IDS.indexOf(v) === -1; });
			return real.length ? real.map(title).join(' + ') : 'Ingen rapportert';
		}
		return title(value);
	};

	/* ---------- Rendering ---------- */

	TriageApp.prototype.render = function () {
		var phase = this.phase();
		var html = '';
		var n = this.visibleSteps.length;

		html += '<div class="get-stage get-anim-' + esc(this.direction) + '" data-phase="' + phase + '" tabindex="-1">';
		if (phase === 'step') { html += this.renderProgress(); }
		if (phase === 'welcome') { html += this.renderWelcome(); }
		else if (phase === 'step') { html += this.renderStep(this.visibleSteps[this.stepIndex - 1]); }
		else if (phase === 'disclaimer') { html += this.renderDisclaimer(); }
		else { html += this.renderResult(); }
		html += '</div>';

		// Overlays (sheets, snackbars)
		html += this.renderShareSheet();
		html += this.renderSnackbar();

		this.el.setAttribute('data-steps', String(n));
		this.el.querySelectorAll('.get-app').forEach(function (node) { node.remove(); });
		var app = document.createElement('div');
		app.className = 'get-app';
		app.innerHTML = html;
		this.el.appendChild(app);

		if (this.direction !== 'none') {
			var stage = app.querySelector('.get-stage');
			if (stage) { stage.focus({ preventScroll: true }); }
		}
	};

	TriageApp.prototype.renderProgress = function () {
		var n = this.visibleSteps.length;
		var pct = Math.round((this.stepIndex / n) * 100);
		var backLink = this.el.querySelector('.gear-engine-triage__back');
		var hasBack = this.stepIndex > 1 || (backLink && backLink.href);
		var backTitle = this.stepIndex === 1 ? 'Tilbake til alle tester' : 'Forrige spørsmål';

		return '<div class="appbar">' +
			(hasBack
				? '<button type="button" class="ibtn sl" data-action="back" title="' + esc(backTitle) + '" aria-label="' + esc(backTitle) + '">' +
				icon('ChevronLeft', 22) +
				'</button>'
				: '') +
			'<span class="title-l">' + esc(this.config.title || this.config.label || 'Symptomsjekker') + '</span>' +
			'<span class="appbar-step num">Spørsmål ' + this.stepIndex + ' av ' + n + '</span>' +
			'</div>' +
			'<div class="steps-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + pct + '">' +
			'<div class="steps-fill" style="width:' + pct + '%"></div>' +
			'</div>';
	};

	TriageApp.prototype.renderResumeBanner = function () {
		if (!this.savedState || this.stepIndex !== 1 || this.savedState.stepIndex <= 1) {
			return '';
		}
		return '<div class="resume-banner">' +
			'<div class="resume-banner__text"><strong>Påbegynt kartlegging funnet</strong><span>Vil du fortsette der du slapp (spørsmål ' + this.savedState.stepIndex + ')?</span></div>' +
			'<div class="resume-banner__actions">' +
			'<button type="button" class="btn text sl" data-action="dismiss-resume" style="height:34px;padding:0 12px;font-size:13px">Start på nytt</button>' +
			'<button type="button" class="btn filled primary sl" data-action="resume" style="height:34px;padding:0 16px;font-size:13px">Fortsett</button>' +
			'</div></div>';
	};

	TriageApp.prototype.renderWelcome = function () {
		var firstStep = this.visibleSteps[0];
		return firstStep ? this.renderStep(firstStep) : '';
	};

	TriageApp.prototype.renderOption = function (step, opt, active) {
		var multi = step.type === 'multiple';
		var isNone = NONE_IDS.indexOf(opt.id) !== -1;
		var cls = 'opt sl';
		if (multi) { cls += ' multi'; }
		if (isNone) { cls += ' none'; }
		if (active) { cls += ' is-active'; }

		return '<button type="button" class="' + cls + '" data-action="' + (multi ? 'multi' : 'single') +
			'" data-step="' + esc(step.id) + '" data-option="' + esc(opt.id) + '" aria-pressed="' + (active ? 'true' : 'false') + '">' +
			'<span class="ot"><b>' + esc(opt.title) + '</b>' +
			(opt.subtitle ? '<small>' + esc(opt.subtitle) + '</small>' : '') + '</span>' +
			'<span class="ctl">' + (active ? icon('Check', 14) : '') + '</span>' +
			'</button>';
	};

	TriageApp.prototype.renderStep = function (step) {
		var self = this;
		var n = this.visibleSteps.length;
		var isLast = this.stepIndex === n;
		var isFlags = step.flags || (step.id && step.id.toLowerCase().indexOf('flag') !== -1);
		var backLink = this.el.querySelector('.gear-engine-triage__back');
		var backLabel = this.stepIndex === 1 ? 'Alle tester' : 'Forrige spørsmål';

		var html = this.renderResumeBanner();

		if (isFlags) {
			html += '<div class="overline" style="margin-top:4px;color:var(--ge-amber,#B5770A)">Viktig sikkerhetssjekk</div>';
		}
		html += '<h2 class="headline-s quiz-question-title">' + esc(step.title) + '</h2>';

		if (step.description) {
			html += '<p class="body-m muted" style="margin-top:6px">' + esc(step.description) + '</p>';
		}
		if (step.helpText) {
			html += '<div style="margin-top:14px;padding:12px 16px;border-radius:14px;background:var(--md-sys-color-secondary-container,#F2F4F7);display:flex;gap:12px;align-items:flex-start">' +
				'<span style="color:var(--md-sys-color-primary,#0C2340);flex:none;margin-top:2px">' + icon('Info', 18) + '</span>' +
				'<span class="body-m" style="color:var(--md-sys-color-on-surface,#0C2340)">' + esc(step.helpText) + '</span></div>';
		}

		var hasAnswer = false;

		if (step.type === 'slider') {
			var current = typeof this.answers[step.id] === 'number' ? this.answers[step.id] : (this.sliderValue || 5);
			this.sliderValue = current;
			hasAnswer = true;
			html += '<div class="painbox">' +
				'<div class="pain-val num" data-role="slider-value" style="color:' + this.painColor(current) + '">' + current + '</div>' +
				'<div class="pain-word" data-role="slider-word" style="color:' + this.painColor(current) + '">' + this.painWord(current) + '</div>' +
				'<input class="slider" type="range" min="0" max="10" step="1" value="' + current + '" style="--p:' + (current * 10) + '%" aria-label="' + esc(step.title) + '">' +
				'<div class="ticks"><span>0 (Ingen)</span><span>5 (Moderat)</span><span>10 (Verst)</span></div>' +
				'<div class="chips-row" style="justify-content:center;margin-top:16px;flex-wrap:wrap">' +
				[[0, 'Ingen'], [2, 'Mild'], [5, 'Moderat'], [7, 'Sterk'], [10, 'Verst']].map(function (x) {
					var on = current === x[0];
					return '<button type="button" class="chip sl' + (on ? ' is-active' : '') + '" data-action="slider-preset" data-value="' + x[0] + '">' + x[1] + '</button>';
				}).join('') +
				'</div></div>';
		} else {
			var selected = this.answers[step.id];
			if (step.type === 'multiple') {
				hasAnswer = Array.isArray(selected) && selected.length > 0;
			} else {
				hasAnswer = selected !== undefined && selected !== null && selected !== '';
			}
			html += '<div class="opts' + (isFlags ? ' flags' : '') + '" role="' + (step.type === 'multiple' ? 'group' : 'radiogroup') + '">';
			(step.options || []).forEach(function (opt) {
				var active = Array.isArray(selected) ? selected.indexOf(opt.id) !== -1 : selected === opt.id;
				html += self.renderOption(step, opt, active, isFlags);
			});
			html += '</div>';
		}

		// Bottom dock: Show 'Neste' button only on multiple choice or slider.
		// On single-choice questions, tapping an option auto-advances.
		var isAutoSingle = step.type !== 'multiple' && step.type !== 'slider';
		if (isAutoSingle) {
			if (this.stepIndex > 1 || (backLink && backLink.href)) {
				html += '<div class="dock dock--auto">' +
					'<button type="button" class="btn text btn-back sl" data-action="back" title="' + esc(backLabel) + '">' +
					icon('ChevronLeft', 18) + ' <span>' + esc(backLabel) + '</span>' +
					'</button>' +
					(hasAnswer
						? '<button type="button" class="btn text btn-next-inline sl" data-action="next"><span>' + (isLast ? 'Fullfør vurdering' : 'Neste') + '</span> ' + icon('ChevronRight', 18) + '</button>'
						: '') +
					'</div>';
			}
		} else {
			html += '<div class="dock">' +
				'<button type="button" class="btn outlined btn-back sl" data-action="back" title="' + esc(backLabel) + '">' +
				icon('ChevronLeft', 18) + ' <span>' + (this.stepIndex === 1 ? 'Alle tester' : 'Forrige') + '</span>' +
				'</button>' +
				'<button type="button" class="btn filled primary sl" data-action="next"' + (hasAnswer ? '' : ' disabled') + '>' +
				(isLast ? 'Fullfør vurdering' : 'Neste steg') + ' ' + icon('ChevronRight', 18) +
				'</button>' +
				'</div>';
		}

		return html;
	};

	TriageApp.prototype.renderDisclaimer = function () {
		return '<div class="appbar">' +
			'<button type="button" class="ibtn sl" data-action="back" title="Endre svar" aria-label="Endre svar">' +
			icon('ChevronLeft', 22) +
			'</button>' +
			'<span class="title-l">' + esc(this.config.title || this.config.label || 'Symptomsjekker') + '</span>' +
			'</div>' +
			'<div class="card xl" style="background:#FFFFFF;border:none;border-radius:24px;padding:32px 28px;box-shadow:0 2px 10px rgba(12,35,64,0.04);margin-top:8px">' +
			'<div style="display:flex;align-items:center;gap:14px;margin-bottom:16px">' +
			'<div style="width:44px;height:44px;border-radius:50%;background:#FEF3C7;color:#78350F;display:grid;place-items:center;flex:none">' +
			icon('AlertTriangle', 22) +
			'</div>' +
			'<div><h3 class="headline-s" style="margin:0">Viktig informasjon</h3><span class="body-s muted">Før du ser din vurdering</span></div>' +
			'</div>' +
			'<p class="body-m" style="line-height:22px;color:var(--md-sys-color-on-surface-variant,#475467)">' +
			'Dette er et digitalt kartleggingsverktøy basert på anerkjente faglige retningslinjer for primærhelsetjenesten. Resultatet er kun ment som et informativt hjelpemiddel, og erstatter ikke en individuell undersøkelse hos lege eller fysioterapeut.' +
			'</p>' +
			'<label class="sl" style="display:flex;align-items:center;gap:12px;margin:24px 0;padding:16px 18px;border-radius:16px;background:var(--md-sys-color-surface-container-low,#F5F7FA);border:1.5px solid ' + (this.disclaimerAccepted ? 'var(--md-sys-color-primary,#0C2340)' : 'transparent') + ';cursor:pointer;transition:border-color 0.15s ease">' +
			'<input type="checkbox" data-role="disclaimer"' + (this.disclaimerAccepted ? ' checked' : '') + ' style="width:20px;height:20px;accent-color:var(--md-sys-color-primary,#0C2340);cursor:pointer">' +
			'<span class="body-m" style="font-weight:600;color:var(--md-sys-color-on-surface,#0C2340)">Jeg forstår og aksepterer dette.</span>' +
			'</label>' +
			'<div style="display:flex;gap:10px;flex-wrap:wrap">' +
			'<button type="button" class="btn outlined sl" data-action="back" style="height:48px;font-size:14.5px;font-weight:600">' +
			icon('ChevronLeft', 18) + ' Endre svar' +
			'</button>' +
			'<button type="button" class="btn filled primary sl" data-action="accept"' + (this.disclaimerAccepted ? '' : ' disabled') + ' style="flex:1;height:48px;font-size:15px;font-weight:600">' +
			'Vis resultat ' + icon('ChevronRight', 18) +
			'</button>' +
			'</div>' +
			'</div>';
	};

	TriageApp.prototype.renderResult = function () {
		var resultObj = this.getEvaluation();
		var ev = resultObj.eval;
		var res = resultObj.diagnosis;
		if (!res) { return ''; }

		var isCritical = res.severity === 'Kritisk';
		var isHigh = isCritical || res.severity === 'Høy';
		var isMod = res.severity === 'Moderat';

		var isFlagStep = function (s) { return s.flags || (s.id && s.id.toLowerCase().indexOf('flag') !== -1); };
		var redFlagStep = this.visibleSteps.filter(isFlagStep)[0];
		var flagCount = 0;
		if (redFlagStep && this.answers[redFlagStep.id]) {
			var flags = Array.isArray(this.answers[redFlagStep.id]) ? this.answers[redFlagStep.id] : [this.answers[redFlagStep.id]];
			flagCount = flags.filter(function (f) { return NONE_IDS.indexOf(f) === -1; }).length;
		}
		var hasAlert = isHigh || flagCount > 0;
		var earlyExit = this.earlyExitFromStep !== null;

		var painStep = this.visibleSteps.filter(function (s) { return s.type === 'slider' || s.id === 'pain'; })[0];
		var painVal = painStep && this.answers[painStep.id] !== undefined ? this.answers[painStep.id] : this.sliderValue;

		var sevPill = isCritical
			? '<span class="pill err">Øyeblikkelig hjelp</span>'
			: (isHigh ? '<span class="pill err">Bør undersøkes</span>'
				: (isMod ? '<span class="pill warn">Moderat</span>' : '<span class="pill tert">Lav alvorlighet</span>'));

		var flagPill = flagCount > 0
			? '<span class="pill err">' + flagCount + ' røde flagg</span>'
			: '<span class="pill tert">Ingen røde flagg</span>';

		var painPill = (!earlyExit && typeof painVal === 'number')
			? '<span class="pill sec num">Smerte: ' + painVal + ' / 10</span>'
			: '';

		var confLabel = '';
		if (!hasAlert && ev && ev.source === 'scoring') {
			if (ev.confidence === 'high') { confLabel = 'Tydelig mønster'; }
			else if (ev.confidence === 'moderate') { confLabel = 'Mest sannsynlig'; }
			else { confLabel = 'Sammensatt bilde'; }
		}
		var confPill = confLabel ? '<span class="pill sec">' + esc(confLabel) + '</span>' : '';

		var diffHtml = '';
		if (!hasAlert && ev && ev.differentials && ev.differentials.length) {
			var diagnosesMap = this.config.diagnoses || {};
			var diffNames = ev.differentials.map(function (d) {
				var dx = diagnosesMap[d.id];
				return dx && dx.title ? dx.title : '';
			}).filter(Boolean);
			if (diffNames.length) {
				diffHtml = '<div style="margin-top:16px;padding-top:14px;border-top:1px solid #EEF2F6;font-size:13.5px;color:var(--md-sys-color-on-surface-variant,#475467)"><strong style="color:var(--md-sys-color-primary,#0C2340)">Aktuelle alternativer ut fra svarene dine:</strong> ' + esc(diffNames.join(', ')) + '</div>';
			}
		} else if (res.patientDiff) {
			diffHtml = '<div style="margin-top:16px;padding-top:14px;border-top:1px solid #EEF2F6;font-size:13.5px;color:var(--md-sys-color-on-surface-variant,#475467)"><strong style="color:var(--md-sys-color-primary,#0C2340)">Kan også ligne på:</strong> ' + esc(res.patientDiff) + '</div>';
		}

		var html = '<div class="get-result">';

		// Top App bar
		html += '<div class="appbar get-noprint">' +
			'<button type="button" class="ibtn sl" data-action="back" title="Endre svar" aria-label="Endre svar">' + icon('ChevronLeft', 22) + '</button>' +
			'<h1 class="title-l" style="flex:1">Ditt resultat</h1>' +
			'<button type="button" class="btn text sl" data-action="open-share" style="height:36px;padding:0 12px;font-size:13px;font-weight:600;color:var(--md-sys-color-on-surface-variant,#475467)">' + icon('Share', 16) + '<span>Del / skriv ut</span></button>' +
			'<button type="button" class="btn text sl" data-action="reset" style="height:36px;padding:0 12px;font-size:13px;font-weight:600;color:var(--md-sys-color-on-surface-variant,#475467)">' + icon('RotateCcw', 16) + '<span>Start på nytt</span></button>' +
			'</div>';

		// Main Diagnosis Card (styled via CSS .hero / .hero.high so high severity shows semantic tint)
		html += '<div class="hero get-plan-printable' + (hasAlert ? ' high' : '') + '">' +
			'<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">' +
			sevPill +
			flagPill +
			confPill +
			painPill +
			'<span class="pill sec">' + esc(res.category) + '</span>' +
			'</div>' +
			'<h2 style="margin:14px 0 8px;font-size:24px;font-weight:700;line-height:1.25;color:var(--md-sys-color-primary,#0C2340)">' + esc(res.title) + '</h2>' +
			'<p style="font-size:15px;line-height:1.6;color:var(--md-sys-color-on-surface-variant,#475467)">' + esc(res.patientDesc) + '</p>' +
			diffHtml +
			'</div>';

		// High severity or red flags alert (Legevakt 116 117 and Nødnummer 113)
		if (hasAlert) {
			var alertTitle = isCritical ? 'Øyeblikkelig medisinsk vurdering' : 'Bli undersøkt av lege';
			var ctaButtons = isCritical
				? '<a class="btn err sl" href="tel:113" style="display:flex;background:#B42318;color:#FFFFFF;text-decoration:none;height:44px;font-size:14.5px;font-weight:600">' +
					icon('Phone', 18) + ' Ring 113 nå (Øyeblikkelig hjelp)' +
					'</a>' +
					'<a class="btn outlined sl" href="tel:116117" style="display:flex;background:#FFFFFF;color:#991B1B;border:1.5px solid #991B1B;text-decoration:none;height:44px;font-size:14.5px;font-weight:600">' +
					icon('Phone', 18) + ' Legevakt 116 117' +
					'</a>'
				: '<a class="btn err sl" href="tel:116117" style="display:flex;background:#B42318;color:#FFFFFF;text-decoration:none;height:44px;font-size:14.5px;font-weight:600">' +
					icon('Phone', 18) + ' Ring Legevakt 116 117' +
					'</a>' +
					'<a class="btn outlined sl" href="tel:113" style="display:flex;background:#FFFFFF;color:#991B1B;border:1.5px solid #991B1B;text-decoration:none;height:44px;font-size:14.5px;font-weight:600">' +
					icon('Phone', 18) + ' Nødnummer 113 (Akutt)' +
					'</a>';

			html += '<div style="margin-top:14px;padding:22px 24px;border-radius:22px;background:var(--md-sys-color-error-container,#FEE2E2);color:var(--md-sys-color-on-error-container,#991B1B);border:1px solid #FCA5A5">' +
				'<h3 class="title-m" style="display:flex;gap:8px;align-items:center;margin-bottom:8px">' +
				icon('AlertTriangle', 20) + ' ' + alertTitle +
				'</h3>' +
				'<p class="body-m" style="margin-bottom:16px;line-height:22px">' +
				esc(res.phase1 || 'Ved akutte eller vedvarende sterke smerter bør du oppsøke lege eller legevakt for en fysisk undersøkelse.') +
				'</p>' +
				'<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px">' +
				ctaButtons +
				'</div>' +
				'</div>';
		} else {
			// Action plan (only for non-high, red-flag-free assessments)
			html += this.renderPlan(res, painVal);
		}

		// Secondary utility row: Helsepersonell (clinical note toggle)
		html += '<div class="get-noprint" style="margin-top:18px;display:flex;justify-content:center">' +
			'<button type="button" class="btn outlined sl" data-action="toggle-note" aria-expanded="false" aria-controls="get-note-' + esc(this.region) + '" style="height:42px;font-size:13.5px;background:#FFFFFF">' +
			icon('Medical', 17) + ' Vis klinisk notat (for lege / fysioterapeut) ' + icon('ChevronDown', 17) +
			'</button>' +
			'</div>';

		// Clinical note (initially hidden, expands on click)
		html += this.renderNote(res, ev, painVal);

		// Training program (only shown when a matching program actually exists)
		if (!isHigh && res.trainingProgram && res.trainingProgram.url) {
			var program = res.trainingProgram;
			var programUrl = safeUrl(program.url);
			if (programUrl) {
				var programTitle = program.title || 'Åpne treningsprogram';
				var programDesc = program.description || 'Øvelser og progresjon tilpasset denne plagen.';

				html += '<div class="get-noprint" style="margin-top:16px;background:#FFFFFF;box-shadow:0 2px 10px rgba(12,35,64,0.04);border-radius:20px;padding:20px 24px;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap">' +
					'<div style="flex:1;min-width:220px">' +
					'<span class="pill tert" style="font-weight:600;gap:6px;margin-bottom:8px">' +
					'<span style="width:6px;height:6px;border-radius:50%;background:var(--ge-green-800,#005236);display:inline-block"></span>' +
					'Treningsprogram' +
					'</span>' +
					'<p class="body-m" style="color:var(--md-sys-color-on-surface-variant,#475467);line-height:1.5;margin:0">' +
					esc(programDesc) +
					'</p></div>' +
					'<a class="btn filled primary sl" style="height:42px;font-size:14px;font-weight:600;padding:0 20px;text-decoration:none;flex-shrink:0" href="' + esc(programUrl) + '"' + (/^https?:\/\//i.test(programUrl) ? ' target="_blank" rel="noopener noreferrer"' : '') + '>' +
					esc(programTitle) + ' ' + icon('ChevronRight', 18) +
					'</a>' +
					'</div>';
			}
		}

		// Optional discreet gear-picker link for specific diagnoses only (0 sales pressure on red flags)
		if (!isHigh && flagCount === 0 && res.gearPicker && res.gearPicker.type) {
			html += this.renderGearLink(res);
		}

		if (earlyExit) {
			html += '<p class="body-s muted get-noprint" style="margin-top:16px;text-align:center">Merk: Dette er et veiledende kartleggingsverktøy og erstatter ikke medisinsk vurdering.</p>';
		}

		html += '</div>';
		return html;
	};

	TriageApp.prototype.printPlan = function () {
		var el = this.el;
		var cls = 'get-print-plan';
		var clear = function () {
			el.classList.remove(cls);
			window.removeEventListener('afterprint', clear);
		};
		el.classList.add(cls);
		window.addEventListener('afterprint', clear);
		window.print();
	};

	TriageApp.prototype.renderPlan = function (res, painVal) {
		var n = 0;
		var step = function (title, body) {
			n++;
			return '<li>' +
				'<span class="n">' + n + '</span>' +
				'<div><h4>' + esc(title) + '</h4>' + body + '</div>' +
				'</li>';
		};

		var html = '<div class="card elevated get-plan-printable" style="margin-top:16px;padding:24px 28px;border:none;border-radius:24px;background:#FFFFFF;box-shadow:0 2px 10px rgba(12,35,64,0.04)">' +
			'<h3 class="title-l">Din plan</h3>' +
			'<ol class="timeline">';

		var guidance = this.getClinicalGuidance(painVal);
		var guidanceHtml = guidance.length
			? '<div class="get-guidance-box">' + guidance.map(function (g) { return '<p>' + esc(g) + '</p>'; }).join('') + '</div>'
			: '';

		if (res.phase1 || guidanceHtml) {
			html += step('Dette bør du gjøre nå', (res.phase1 ? '<p style="margin-top:4px">' + esc(res.phase1) + '</p>' : '') + guidanceHtml);
		}
		if (res.exercises && res.exercises.length) {
			html += step('Anbefalte tiltak', '<div class="tiltak-chips">' +
				res.exercises.map(function (ex) {
					return '<div class="tiltak-chip">' +
						'<span style="color:var(--ge-green-800,#005236);flex:none">' + icon('Check', 16) + '</span>' +
						'<span>' + esc(ex) + '</span>' +
						'</div>';
				}).join('') +
				'</div>');
		}
		html += step('Veien videre', '<p style="margin-top:4px">Når de akutte smertene legger seg, bygger du opp styrken igjen med gradert trening for å forhindre tilbakefall.</p>');
		html += '</ol></div>';

		return html;
	};

	TriageApp.prototype.renderGearLink = function (res) {
		var gp = res && res.gearPicker;
		if (!gp || !gp.type) {
			return '';
		}
		var baseUrl = safeUrl(this.config.pickerHubUrl) || '/utstyrsvelgere/';
		var targetUrl = baseUrl + (baseUrl.indexOf('?') === -1 ? '?' : '&') + 'type=' + encodeURIComponent(gp.type);
		var title = gp.title || 'Aktuelt hjelpemiddel for denne plagen';
		var cta = gp.cta || 'Åpne utstyrsvelger';

		return '<div class="get-noprint" style="margin-top:14px;padding:14px 18px;border-radius:16px;background:var(--md-sys-color-surface-container-low,#F5F7FA);border:1px solid var(--md-sys-color-outline-variant,#E4E7EC);display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap">' +
			'<span class="body-m" style="color:var(--md-sys-color-on-surface,#0C2340);font-weight:500">' + esc(title) + '</span>' +
			'<a href="' + esc(targetUrl) + '" class="btn outlined sl" style="height:38px;font-size:13.5px;font-weight:600;padding:0 16px;text-decoration:none;background:#FFFFFF;flex-shrink:0">' +
			esc(cta) + ' ' + icon('ChevronRight', 16) +
			'</a>' +
			'</div>';
	};

	TriageApp.prototype.renderNote = function (res, ev, painVal) {
		var self = this;
		if (!this.noteId) {
			this.noteId = 'GE-' + String(Date.now()).slice(-6);
		}
		var date = new Date().toLocaleDateString('no-NO');
		var isFlagStep = function (s) { return s.flags || (s.id && s.id.toLowerCase().indexOf('flag') !== -1); };
		var redFlagStep = this.visibleSteps.filter(isFlagStep)[0];
		var earlyExit = this.earlyExitFromStep !== null;

		var html = '<div id="get-note-' + esc(this.region) + '" class="doc-box" data-role="note" style="display:none">' +
			'<div style="display:flex;justify-content:space-between;align-items:flex-start;border-bottom:1px solid var(--md-sys-color-outline-variant,#E4E7EC);padding-bottom:12px;margin-bottom:16px">' +
			'<div>' +
			'<h4 style="font-size:16px;font-weight:700;color:var(--md-sys-color-primary,#0C2340)">Klinisk konsultasjonsnotat</h4>' +
			'<span class="body-s muted">ID: <b>' + esc(this.noteId) + '</b> · Algoritme: ' + esc(this.config.title) + '</span>' +
			'</div>' +
			'<div style="text-align:right" class="body-s muted">' +
			'<strong style="color:var(--md-sys-color-primary,#0C2340)">' + esc(date) + '</strong><br><span>Autogenerert</span>' +
			'</div></div>';

		var anamnesisSteps = this.visibleSteps.filter(function (s, idx) {
			if (isFlagStep(s)) { return false; }
			if (earlyExit && idx >= self.earlyExitFromStep) { return false; }
			return true;
		});

		html += '<div class="overline" style="margin-bottom:6px">1. Anamnese (pasientrapportert)</div>' +
			'<table class="get-table"><tbody>';
		anamnesisSteps.forEach(function (step) {
			html += '<tr><th scope="row">' + esc(step.title) + '</th><td>' + esc(self.readableAnswer(step, self.answers[step.id])) + '</td></tr>';
		});
		html += '</tbody></table>';

		var next = 2;
		if (redFlagStep && this.answers[redFlagStep.id]) {
			var flags = Array.isArray(this.answers[redFlagStep.id]) ? this.answers[redFlagStep.id] : [this.answers[redFlagStep.id]];
			var real = flags.filter(function (f) { return NONE_IDS.indexOf(f) === -1; });
			html += '<div class="overline" style="margin:20px 0 6px">' + next++ + '. Sikkerhet og røde flagg</div>' +
				(real.length
					? '<div style="padding:10px 14px;border-radius:8px;background:var(--md-sys-color-error-container,#FEE2E2);color:var(--md-sys-color-on-error-container,#991B1B);font-size:13.5px;display:flex;gap:8px;align-items:center">' +
					icon('AlertTriangle', 18) + ' <b>Mulige varselsymptomer:</b> ' + esc(this.readableAnswer(redFlagStep, real)) + '</div>'
					: '<div style="padding:10px 14px;border-radius:8px;background:var(--ge-green-100,#DCF5E8);color:var(--ge-green-800,#005236);font-size:13.5px;display:flex;gap:8px;align-items:center">' +
					icon('Check', 18) + ' <b>Ingen varselsymptomer (røde flagg) avdekket.</b></div>');
		}

		html += '<div class="overline" style="margin:20px 0 6px">' + next + '. Klinisk vurdering (arbeidshypotese)</div>' +
			'<p class="body-m" style="font-weight:600;color:var(--md-sys-color-primary,#0C2340);line-height:22px;margin-bottom:12px">' +
			esc(res.clinicalHypothesis || res.patientDesc) +
			'</p>';

		if (ev && ev.matchedCriteria && ev.matchedCriteria.length) {
			html += '<div class="get-note-meta"><strong>Støttende funn:</strong> ' + esc(ev.matchedCriteria.join(' · ')) + '</div>';
		}
		if (ev && ev.differentials && ev.differentials.length) {
			var diagnosesMap = this.config.diagnoses || {};
			var diffItems = ev.differentials.map(function (d) {
				var dx = diagnosesMap[d.id];
				if (!dx) { return ''; }
				var codes = [dx.icpc2 ? 'ICPC-2: ' + dx.icpc2 : '', dx.icd10 ? 'ICD-10: ' + dx.icd10 : ''].filter(Boolean).join(', ');
				return '<li>' + esc(dx.title) + (codes ? ' (' + esc(codes) + ')' : '') + '</li>';
			}).filter(Boolean);
			if (diffItems.length) {
				html += '<div class="get-note-meta"><strong>Differensialdiagnoser (rangert etter svar):</strong><ul>' + diffItems.join('') + '</ul></div>';
			}
		}

		var irrBadge = '';
		if (!earlyExit && typeof painVal === 'number') {
			var irrLabel = painVal >= 7 ? 'Høy' : (painVal >= 4 ? 'Moderat' : 'Lav');
			irrBadge = '<span class="code-badge">Irritabilitet: ' + esc(irrLabel) + ' (' + painVal + '/10)</span>';
		}

		html += '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">' +
			(res.icpc2 ? '<span class="code-badge">ICPC-2: ' + esc(res.icpc2) + '</span>' : '') +
			(res.icd10 ? '<span class="code-badge">ICD-10: ' + esc(res.icd10) + '</span>' : '') +
			'<span class="code-badge">Kategori: ' + esc(res.category) + '</span>' +
			irrBadge +
			'</div>' +
			'<div class="get-noprint" style="display:flex;justify-content:flex-end;margin-top:16px">' +
			'<button type="button" class="btn outlined sl" data-action="print" style="height:36px;font-size:13px;padding:0 16px">' +
			icon('Printer', 16) + ' Skriv ut notat' +
			'</button>' +
			'</div>' +
			'</div>';

		return html;
	};

	function boot() {
		document.querySelectorAll('.gear-engine-triage').forEach(function (el) {
			if (el.getAttribute('data-initialized')) { return; }
			var script = el.querySelector('script.gear-engine-triage__config');
			if (!script) { return; }
			try {
				var config = JSON.parse(script.textContent);
				el.setAttribute('data-initialized', 'true');
				new TriageApp(el, config, el.getAttribute('data-region') || 'default').init();
			} catch (e) {
				el.insertAdjacentHTML('beforeend', '<p class="get-error">Kunne ikke laste kartleggingen.</p>');
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})(window);
