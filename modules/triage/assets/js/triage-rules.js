/**
 * Gear Engine Triage: declarative rule evaluator.
 *
 * Pure functions with no DOM access, so it runs in the browser and in Node tests.
 *
 * Condition shapes:
 *   { field, op, value }  where op is eq | neq | in | notIn | includes | notIncludes | empty | notEmpty | gte | lte | gt | lt
 *   { all: [ ... ] }      every condition matches
 *   { any: [ ... ] }      at least one condition matches
 *   { not: { ... } }      negation
 *
 * Evaluation layers:
 *   1. config.rules   — hard safety / urgent referral rules (first-match-wins)
 *   2. config.scoring — weighted clinical scoring for non-urgent diagnoses
 *   3. config.defaultDiagnosis fallback
 *
 * @package GearEngine
 */
(function (root, factory) {
	'use strict';
	if (typeof module === 'object' && module.exports) {
		module.exports = factory();
	} else {
		root.GearEngineTriageRules = factory();
	}
})(typeof self !== 'undefined' ? self : this, function () {
	'use strict';

	var NONE_IDS = ['ingen', 'none'];

	function asArray(value) {
		return Array.isArray(value) ? value : [];
	}

	function isEmpty(value) {
		return value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0);
	}

	function matches(condition, answers) {
		if (!condition || typeof condition !== 'object') {
			return false;
		}
		if (Array.isArray(condition.all)) {
			return condition.all.every(function (c) { return matches(c, answers); });
		}
		if (Array.isArray(condition.any)) {
			return condition.any.some(function (c) { return matches(c, answers); });
		}
		if (condition.not) {
			return !matches(condition.not, answers);
		}

		var actual = answers ? answers[condition.field] : undefined;
		var expected = condition.value;

		switch (condition.op) {
			case 'eq':
				return actual === expected;
			case 'neq':
				return actual !== expected;
			case 'in':
				return asArray(expected).indexOf(actual) !== -1;
			case 'notIn':
				return asArray(expected).indexOf(actual) === -1;
			case 'includes':
				return asArray(actual).indexOf(expected) !== -1;
			case 'notIncludes':
				return asArray(actual).indexOf(expected) === -1;
			case 'empty':
				return isEmpty(actual);
			case 'notEmpty':
				return !isEmpty(actual);
			case 'gte':
				return typeof actual === 'number' && actual >= expected;
			case 'lte':
				return typeof actual === 'number' && actual <= expected;
			case 'gt':
				return typeof actual === 'number' && actual > expected;
			case 'lt':
				return typeof actual === 'number' && actual < expected;
			default:
				return false;
		}
	}

	/**
	 * Return true when any real red-flag option is selected.
	 */
	function hasRedFlag(config, answers) {
		var steps = asArray(config && config.steps);
		var flagStep = null;
		for (var i = 0; i < steps.length; i++) {
			var s = steps[i];
			if (s && (s.flags === true || (s.id && s.id.toLowerCase().indexOf('flag') !== -1))) {
				flagStep = s;
				break;
			}
		}
		if (!flagStep || !answers || !answers[flagStep.id]) {
			return false;
		}
		var raw = answers[flagStep.id];
		var vals = Array.isArray(raw) ? raw : [raw];
		return vals.some(function (v) {
			return v && NONE_IDS.indexOf(v) === -1;
		});
	}

	/**
	 * Full two-layer evaluation: hard safety rules first, then weighted clinical scoring.
	 */
	function evaluate(config, answers) {
		var rules = asArray(config && config.rules);
		for (var i = 0; i < rules.length; i++) {
			if (matches(rules[i].when, answers)) {
				return {
					diagnosis: rules[i].diagnosis,
					source: 'rule',
					confidence: 'high',
					score: null,
					matchedCriteria: [],
					differentials: []
				};
			}
		}

		if (config && Array.isArray(config.scoring) && config.scoring.length > 0) {
			var candidates = [];
			for (var j = 0; j < config.scoring.length; j++) {
				var entry = config.scoring[j];
				if (!entry || !entry.diagnosis) {
					continue;
				}
				if (entry.required && !matches(entry.required, answers)) {
					continue;
				}
				var score = 0;
				var matched = [];
				var criteria = asArray(entry.criteria);
				for (var k = 0; k < criteria.length; k++) {
					var crit = criteria[k];
					if (crit && matches(crit.when, answers)) {
						var w = typeof crit.weight === 'number' ? crit.weight : 0;
						score += w;
						if (w > 0 && crit.label) {
							matched.push(crit.label);
						}
					}
				}
				var minScore = typeof entry.minScore === 'number' ? entry.minScore : 1;
				if (score >= minScore) {
					candidates.push({
						id: entry.diagnosis,
						score: score,
						matched: matched,
						order: j
					});
				}
			}

			if (candidates.length > 0) {
				candidates.sort(function (a, b) {
					return (b.score - a.score) || (a.order - b.order);
				});
				var top = candidates[0];
				var second = candidates[1] || null;
				var confidence = 'low';
				if (top.score >= 5 && (!second || (top.score - second.score) >= 3)) {
					confidence = 'high';
				} else if (top.score >= 3) {
					confidence = 'moderate';
				}

				var differentials = [];
				var seen = {};
				seen[top.id] = true;
				var threshold = Math.max(2, top.score - 3);
				for (var m = 1; m < candidates.length && differentials.length < 2; m++) {
					var c = candidates[m];
					if (!seen[c.id] && c.score >= threshold) {
						seen[c.id] = true;
						differentials.push({
							id: c.id,
							score: c.score,
							matched: c.matched
						});
					}
				}

				return {
					diagnosis: top.id,
					source: 'scoring',
					confidence: confidence,
					score: top.score,
					matchedCriteria: top.matched,
					differentials: differentials
				};
			}
		}

		return {
			diagnosis: config ? config.defaultDiagnosis : null,
			source: 'default',
			confidence: 'low',
			score: 0,
			matchedCriteria: [],
			differentials: []
		};
	}

	/**
	 * Return the diagnosis id of the first matching rule, highest-scoring candidate, or default.
	 */
	function resolveDiagnosis(config, answers) {
		return evaluate(config, answers).diagnosis;
	}

	return {
		matches: matches,
		hasRedFlag: hasRedFlag,
		evaluate: evaluate,
		resolveDiagnosis: resolveDiagnosis
	};
});
