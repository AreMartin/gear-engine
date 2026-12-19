/**
 * Gear Affiliate Engine Admin Script
 */
(function($) {
	'use strict';

	$(function() {
		// Category Presets
		var defaultCatPresets = [
			'Tredemølle',
			'Romaskin',
			'Spinningsykkel',
			'Ergometersykkel',
			'Ellipsemaskin',
			'Treningsbenk',
			'Vektstang',
			'Vektvest',
			'Manualer',
			'Kettlebell',
			'Knestøtte',
			'Ankelstøtte',
			'Ryggbelte',
			'Massasjepistol',
			'Foam roller',
			'Treningsstrikk'
		];

		// Parse initial categories
		var initialCats = [];
		if (gaeAdminData && gaeAdminData.allowedCategories) {
			initialCats = gaeAdminData.allowedCategories.split(/[\r\n,]+/).map(function(s) {
				return $.trim(s);
			}).filter(function(s) {
				return s.length > 0;
			});
		}

		// Merge presets so user can easily toggle inactive ones on
		var allCategoryNames = [];
		$.each(initialCats, function(i, cat) {
			if (allCategoryNames.indexOf(cat) === -1) {
				allCategoryNames.push(cat);
			}
		});
		$.each(defaultCatPresets, function(i, preset) {
			var exists = false;
			$.each(allCategoryNames, function(j, existing) {
				if (existing.toLowerCase() === preset.toLowerCase()) {
					exists = true;
					return false;
				}
			});
			if (!exists) {
				allCategoryNames.push(preset);
			}
		});

		var $pillsWrap = $('#gae-category-pills');
		var $catTextarea = $('#gae_allowed_categories');

		function renderCategoryPills() {
			if (!$pillsWrap.length) return;
			$pillsWrap.empty();

			$.each(allCategoryNames, function(i, cat) {
				var isActive = false;
				$.each(initialCats, function(j, act) {
					if (act.toLowerCase() === cat.toLowerCase()) {
						isActive = true;
						return false;
					}
				});

				var $pill = $('<span class="gae-pill' + (isActive ? ' is-active' : '') + '"></span>');
				$pill.append('<span class="gae-pill-check">✓</span>');
				$pill.append($('<span class="gae-pill-label"></span>').text(cat));

				// Allow custom categories to be deleted
				var isDefault = false;
				$.each(defaultCatPresets, function(k, def) {
					if (def.toLowerCase() === cat.toLowerCase()) {
						isDefault = true;
						return false;
					}
				});

				if (!isDefault) {
					var $remove = $('<span class="gae-pill-remove" title="Fjern kategori">×</span>');
					$remove.on('click', function(e) {
						e.stopPropagation();
						allCategoryNames = allCategoryNames.filter(function(c) {
							return c.toLowerCase() !== cat.toLowerCase();
						});
						initialCats = initialCats.filter(function(c) {
							return c.toLowerCase() !== cat.toLowerCase();
						});
						renderCategoryPills();
						syncCatTextarea();
					});
					$pill.append($remove);
				}

				$pill.on('click', function() {
					$(this).toggleClass('is-active');
					syncCatTextarea();
				});

				$pillsWrap.append($pill);
			});
		}

		function getActiveCategories() {
			var active = [];
			$pillsWrap.find('.gae-pill.is-active').each(function() {
				active.push($.trim($(this).find('.gae-pill-label').text()));
			});
			return active;
		}

		var filterAutoSaveTimer = null;
		function autoSaveFiltersSilent() {
			if (!gaeAdminData || !gaeAdminData.ajaxUrl || !gaeAdminData.syncNonce) return;
			clearTimeout(filterAutoSaveTimer);
			filterAutoSaveTimer = setTimeout(function() {
				$.post(gaeAdminData.ajaxUrl, {
					action: 'gae_save_dashboard_filters',
					nonce: gaeAdminData.syncNonce,
					categories: getActiveCategories().join(', '),
					excluded_keywords: (typeof blockedKeywords !== 'undefined' ? blockedKeywords.join(', ') : '')
				});
			}, 300);
		}

		function syncCatTextarea() {
			var active = getActiveCategories();
			if ($catTextarea.length) {
				$catTextarea.val(active.join(', '));
			}
			autoSaveFiltersSilent();
		}

		renderCategoryPills();

		// Add Category button
		$('#gae-add-cat-btn').on('click', function(e) {
			e.preventDefault();
			var val = $.trim($('#gae-new-cat-input').val());
			if (!val) return;

			var exists = false;
			$.each(allCategoryNames, function(i, c) {
				if (c.toLowerCase() === val.toLowerCase()) {
					exists = true;
					return false;
				}
			});

			if (!exists) {
				allCategoryNames.push(val);
			}
			if (initialCats.indexOf(val) === -1) {
				initialCats.push(val);
			}
			$('#gae-new-cat-input').val('');
			renderCategoryPills();
			syncCatTextarea();
		});

		$('#gae-new-cat-input').on('keypress', function(e) {
			if (e.which === 13) {
				e.preventDefault();
				$('#gae-add-cat-btn').trigger('click');
			}
		});

		// Select All / Deselect All
		$('#gae-select-all-cats').on('click', function(e) {
			e.preventDefault();
			$pillsWrap.find('.gae-pill').addClass('is-active');
			syncCatTextarea();
		});

		$('#gae-clear-all-cats').on('click', function(e) {
			e.preventDefault();
			$pillsWrap.find('.gae-pill').removeClass('is-active');
			syncCatTextarea();
		});

		// Blocked Keywords Chips
		var blockedKeywords = [];
		if (gaeAdminData && gaeAdminData.excludedKeywords) {
			blockedKeywords = gaeAdminData.excludedKeywords.split(/[\r\n,]+/).map(function(s) {
				return $.trim(s);
			}).filter(function(s) {
				return s.length > 0;
			});
		}

		var $chipsWrap = $('#gae-keyword-chips');
		var $kwTextarea = $('#gae_excluded_keywords');

		function renderKeywordChips() {
			if (!$chipsWrap.length) return;
			$chipsWrap.empty();

			$.each(blockedKeywords, function(i, kw) {
				var $chip = $('<span class="gae-chip"></span>');
				$chip.append($('<span class="gae-chip-label"></span>').text(kw));
				var $remove = $('<span class="gae-chip-remove" title="Fjern blokkering">×</span>');
				$remove.on('click', function() {
					blockedKeywords.splice(i, 1);
					renderKeywordChips();
					syncKwTextarea();
				});
				$chip.append($remove);
				$chipsWrap.append($chip);
			});
		}

		function syncKwTextarea() {
			if ($kwTextarea.length) {
				$kwTextarea.val(blockedKeywords.join(', '));
			}
		}

		renderKeywordChips();

		// Add Blocked Keyword button
		$('#gae-add-kw-btn').on('click', function(e) {
			e.preventDefault();
			var val = $.trim($('#gae-new-kw-input').val());
			if (!val) return;

			var exists = false;
			$.each(blockedKeywords, function(i, k) {
				if (k.toLowerCase() === val.toLowerCase()) {
					exists = true;
					return false;
				}
			});

			if (!exists) {
				blockedKeywords.push(val);
			}
			$('#gae-new-kw-input').val('');
			renderKeywordChips();
			syncKwTextarea();
			autoSaveFiltersSilent();
		});

		$('#gae-new-kw-input').on('keypress', function(e) {
			if (e.which === 13) {
				e.preventDefault();
				$('#gae-add-kw-btn').trigger('click');
			}
		});

		// Limit Selector Buttons
		$('.gae-limit-btn').on('click', function(e) {
			e.preventDefault();
			var lim = $(this).data('limit');
			$('#gae-quick-limit-input').val(lim);
			$('.gae-limit-btn').removeClass('is-active');
			$(this).addClass('is-active');

			var $formMaxInput = $('#gae_max_items_per_sync');
			if ($formMaxInput.length) {
				$formMaxInput.val(lim);
			}
		});

		$('#gae-quick-limit-input').on('input change', function() {
			var val = parseInt($(this).val(), 10) || 0;
			$('.gae-limit-btn').removeClass('is-active');
			$('.gae-limit-btn[data-limit="' + val + '"]').addClass('is-active');

			var $formMaxInput = $('#gae_max_items_per_sync');
			if ($formMaxInput.length) {
				$formMaxInput.val(val);
			}
		});

		// Synchronize Quick Filters with Settings Form
		$('#gae-quick-in-stock').on('change', function() {
			var checked = $(this).is(':checked');
			$('#gae_only_in_stock').val(checked ? '1' : '0').prop('checked', checked);
		});

		$('#gae-quick-min-price').on('input change', function() {
			$('#gae_min_price').val($(this).val());
		});

		$('#gae-quick-max-price').on('input change', function() {
			$('#gae_max_price').val($(this).val());
		});

		$('#gae-quick-min-discount').on('input change', function() {
			$('#gae_min_discount_pct').val($(this).val());
		});

		// ==========================================
		// Partner Feeds Card Interactive Management
		// ==========================================
		var maxFeedSlots = (gaeAdminData && gaeAdminData.maxFeedSlots) ? parseInt(gaeAdminData.maxFeedSlots, 10) : 15;
		var isSyncRunning = false;
		var isSyncCancelled = false;
		var activeSessionId = '';
		var hasUnsavedFeeds = false;

		$(document).on('change input', '.gae-feed-enabled-toggle, .gae-feed-name-input, .gae-network-select, .gae-mode-select, .gae-feed-url-input, .gae-feed-keywords-input', function() {
			hasUnsavedFeeds = true;
		});

		$(document).on('change', '.gae-mode-select', function() {
			var $row = $(this).closest('.gae-feed-row');
			$row.find('.gae-feed-keywords-input').toggleClass('is-hidden', $(this).val() !== 'filtered');
		});

		function syncHiddenFormFields() {
			if ($catTextarea.length) {
				$catTextarea.val(getActiveCategories().join(', '));
			}
			if ($kwTextarea.length) {
				$kwTextarea.val(blockedKeywords.join(', '));
			}
			$('#gae_min_price').val($('#gae-quick-min-price').val());
			$('#gae_max_price').val($('#gae-quick-max-price').val());
			$('#gae_min_discount_pct').val($('#gae-quick-min-discount').val());
			var inStock = $('#gae-quick-in-stock').is(':checked');
			$('#gae_only_in_stock').val(inStock ? '1' : '0');
			$('#gae_max_items_per_sync').val($('#gae-quick-limit-input').val());
		}

		$('#gae-main-settings-form').on('submit', function() {
			syncHiddenFormFields();
			hasUnsavedFeeds = false;
		});

		function updateFeedCounters() {
			var totalSlots = maxFeedSlots;
			var visibleSlots = $('.gae-feed-row:not(.gae-slot-hidden)').length;
			var activeSlots = 0;

			$('.gae-feed-row').each(function() {
				var isChecked = $(this).find('.gae-feed-enabled-toggle').is(':checked');
				var hasUrl = $.trim($(this).find('.gae-feed-url-input').val()).length > 0;
				if (isChecked && hasUrl) {
					activeSlots++;
				}
			});

			$('#gae-feed-active-badge').text(activeSlots + ' aktiv(e) av ' + totalSlots);
			$('#gae-active-feeds-stat').text(activeSlots + ' av ' + totalSlots);

			var remaining = totalSlots - visibleSlots;
			var $addBtn = $('#gae-add-feed-btn');
			if (remaining > 0) {
				$addBtn.prop('disabled', false).find('.gae-add-feed-text').text('Legg til partnerfeed (' + remaining + ' ledige plasser)');
			} else {
				$addBtn.prop('disabled', true).find('.gae-add-feed-text').text('Alle ' + totalSlots + ' feedplasser er i bruk');
			}
		}

		// Toggle switch active/paused
		$(document).on('change', '.gae-feed-enabled-toggle', function() {
			var isChecked = $(this).is(':checked');
			var $row = $(this).closest('.gae-feed-row');
			var $pill = $row.find('.gae-status-pill');

			if (isChecked) {
				$row.removeClass('is-paused');
				$pill.removeClass('is-paused').addClass('is-active').text('Aktiv');
			} else {
				$row.addClass('is-paused');
				$pill.removeClass('is-active').addClass('is-paused').text('Pauset');
			}
			updateFeedCounters();
		});

		// Auto-detect network when typing/pasting URL
		$(document).on('input paste change', '.gae-feed-url-input', function() {
			var val = ($(this).val() || '').toLowerCase();
			var $row = $(this).closest('.gae-feed-row');
			var $select = $row.find('.gae-network-select');

			if (val.indexOf('adtraction.') !== -1) {
				$select.val('Adtraction');
			} else if (val.indexOf('tradetracker.') !== -1) {
				$select.val('TradeTracker');
			} else if (val.indexOf('tradedoubler.') !== -1) {
				$select.val('TradeDoubler');
			} else if (val.indexOf('addrevenue.') !== -1) {
				$select.val('Addrevenue');
			}
			updateFeedCounters();
		});

		// Add Feed Button
		$('#gae-add-feed-btn').on('click', function(e) {
			e.preventDefault();
			var $hiddenRow = $('.gae-feed-row.gae-slot-hidden').first();
			if ($hiddenRow.length) {
				$hiddenRow.removeClass('gae-slot-hidden');
				$hiddenRow.find('.gae-feed-name-input').focus();
				updateFeedCounters();
			}
		});

		// Remove Feed Button
		$(document).on('click', '.gae-remove-feed-btn', function(e) {
			e.preventDefault();
			var $row = $(this).closest('.gae-feed-row');
			$row.find('.gae-feed-name-input').val('');
			$row.find('.gae-feed-url-input').val('');
			$row.find('.gae-network-select').val('Adtraction');
			$row.find('.gae-mode-select').val('all');
			$row.find('.gae-feed-keywords-input').val('').addClass('is-hidden');
			$row.find('.gae-feed-test-result').empty();
			$row.find('.gae-feed-enabled-toggle').prop('checked', false).trigger('change');

			var visibleRows = $('.gae-feed-row:not(.gae-slot-hidden)').length;
			if (visibleRows > 1) {
				$row.addClass('gae-slot-hidden');
				$('#gae-feeds-tbody').append($row);
			}
			updateFeedCounters();
		});

		// Test Feed Connection Probe Button
		$(document).on('click', '.gae-test-feed-btn', function(e) {
			e.preventDefault();
			var $btn = $(this);
			var $row = $btn.closest('.gae-feed-row');
			var url = $.trim($row.find('.gae-feed-url-input').val());
			var $result = $row.find('.gae-feed-test-result');

			if (!url) {
				$result.html('<span class="gae-badge-error">⚠ Skriv inn feed-URL først</span>');
				return;
			}

			$btn.prop('disabled', true);
			$result.html('<span class="spinner is-active" style="float:none; margin:0 4px 0 0; vertical-align:middle;"></span> <span style="color:#64748b;">Tester tilkobling...</span>');

			$.ajax({
				url: gaeAdminData.ajaxUrl,
				type: 'POST',
				dataType: 'json',
				data: {
					action: 'gae_test_feed_url',
					nonce: gaeAdminData.syncNonce,
					url: url
				}
			})
			.done(function(response) {
				if (response.success) {
					$result.empty().append($('<span class="gae-badge-success"></span>').text('✓ ' + response.data.message));
				} else {
					var err = (response.data && response.data.message) ? response.data.message : 'Tilkobling feilet';
					$result.empty().append($('<span class="gae-badge-error"></span>').text('⚠ ' + err));
				}
			})
			.fail(function(xhr, status, error) {
				$result.empty().append($('<span class="gae-badge-error"></span>').text('⚠ Forespørsel feilet (' + error + ')'));
			})
			.always(function() {
				$btn.prop('disabled', false);
			});
		});

		// 1. Chunked Sync + Background Queue + Dry-Run Preview
		var $syncBtn = $('#gae-sync-now-btn');
		var $bgSyncBtn = $('#gae-bg-sync-btn');
		var $syncSpinner = $('#gae-sync-spinner');
		var $syncStatus = $('#gae-sync-status-msg');
		var $progressBox = $('#gae-sync-progress');
		var $progressFill = $('#gae-progress-fill');
		var $progressLabel = $('#gae-progress-feed-label');
		var $progressCounters = $('#gae-progress-counters');
		var $cancelSyncBtn = $('#gae-cancel-sync-btn');
		var $previewPanel = $('#gae-preview-panel');

		function collectFilterPostData(targetFeed) {
			return {
				nonce: gaeAdminData.syncNonce,
				max_items: $('#gae-quick-limit-input').val(),
				target_feed: targetFeed || '',
				only_in_stock: $('#gae-quick-in-stock').is(':checked') ? 1 : 0,
				min_price: $('#gae-quick-min-price').val(),
				max_price: $('#gae-quick-max-price').val(),
				min_discount_pct: $('#gae-quick-min-discount').val(),
				categories: getActiveCategories().join(', '),
				excluded_keywords: blockedKeywords.join(', '),
				save_filters: 1
			};
		}

		function setSyncControlsDisabled(disabled) {
			$syncBtn.prop('disabled', disabled);
			$bgSyncBtn.prop('disabled', disabled);
			$('.gae-sync-single-feed-btn').prop('disabled', disabled);
		}

		function updateCatalogCounter(totalProducts) {
			if (typeof totalProducts !== 'number') return;
			var $totalEl = $('#gae-total-products-val');
			if ($totalEl.length) {
				var capHtml = $totalEl.find('span').prop('outerHTML') || '';
				$totalEl.html(totalProducts.toLocaleString() + (capHtml ? ' ' + capHtml : ''));
			}
		}

		function updateLastReportBanner(rep) {
			if (!rep) return;
			$('#gae-last-sync-val').text('Akkurat nå');
			var $repEl = $('#gae-last-sync-report');
			if (!$repEl.length) return;

			var summaryText = 'Nye: ' + (rep.inserted || 0) +
				' | Oppdatert: ' + (rep.updated || 0) +
				' | Uendret: ' + (rep.unchanged || 0) +
				' | Merket utsolgt: ' + (rep.marked_out_of_stock || 0) +
				' | Filtrert bort: ' + (rep.skipped || 0) +
				' | Behandlet: ' + (rep.processed || 0);
			$repEl.find('span').first().text(summaryText);

			$repEl.find('.gae-report-errors').remove();
			if (rep.errors && rep.errors.length) {
				$('<div class="gae-report-errors" style="color:#ef4444; margin-top:4px;"></div>').text(rep.errors.join(' | ')).appendTo($repEl);
			}
			$repEl.find('.gae-report-skips').remove();
			if (rep.skip_reasons && Object.keys(rep.skip_reasons).length) {
				var skipGroups = {};
				Object.keys(rep.skip_reasons).forEach(function(reason) {
					var group = String(reason).replace(/\s*\([^()]*\)\s*$/, '').trim() || String(reason);
					skipGroups[group] = (skipGroups[group] || 0) + rep.skip_reasons[reason];
				});
				var skipEntries = Object.keys(skipGroups).map(function(k) { return [k, skipGroups[k]]; }).sort(function(a, b) { return b[1] - a[1]; });
				var fmt = function(list) { return list.map(function(e) { return e[0] + ' \u00d7' + e[1]; }).join(' | '); };
				var $skipDiv = $('<div class="gae-report-skips" style="color:#b45309; margin-top:4px; font-size:12px;"></div>');
				$skipDiv.text(fmt(skipEntries.slice(0, 5)));
				if (skipEntries.length > 5) {
					var $det = $('<details style="margin-top:2px;"></details>');
					$('<summary style="cursor:pointer;"></summary>').text('Vis alle årsaker (' + skipEntries.length + ')').appendTo($det);
					$('<div></div>').text(fmt(skipEntries)).appendTo($det);
					$skipDiv.append($det);
				}
				var $errDiv = $repEl.find('.gae-report-errors');
				if ($errDiv.length) {
					$skipDiv.insertBefore($errDiv);
				} else {
					$skipDiv.appendTo($repEl);
				}
			}
		}

		function runChunkedSync(targetFeed) {
			if (isSyncRunning) return;
			if (hasUnsavedFeeds) {
				$syncStatus.css('color', '#b45309').text('Tips: Klikk «Lagre alle innstillinger» først hvis du har endret feed-URL eller importmodus.');
			} else {
				$syncStatus.text('');
			}

			isSyncRunning = true;
			isSyncCancelled = false;
			activeSessionId = '';
			var retryCount = 0;
			var maxRetries = 3;
			var busyWaitCount = 0;
			var maxBusyWaits = 8;
			setSyncControlsDisabled(true);
			$syncSpinner.addClass('is-active');
			$progressBox.slideDown(150);
			$progressFill.css('width', '8%');
			$progressLabel.text(targetFeed ? ('Synkroniserer ' + targetFeed + '...') : 'Starter synkronisering...');
			$progressCounters.text('Laster ned feed og forbereder indeksering...');

			function stepChunk() {
				if (isSyncCancelled) return;

				var payload;
				if (!activeSessionId) {
					payload = collectFilterPostData(targetFeed);
					payload.action = 'gae_sync_chunk';
				} else {
					payload = {
						action: 'gae_sync_chunk',
						nonce: gaeAdminData.syncNonce,
						session_id: activeSessionId
					};
				}

				$.ajax({
					url: gaeAdminData.ajaxUrl,
					type: 'POST',
					dataType: 'json',
					timeout: 120000,
					data: payload
				})
				.done(function(response) {
					if (isSyncCancelled) return;
					retryCount = 0;
					if (!response.success) {
						var err = (response.data && response.data.message) ? response.data.message : gaeAdminData.strings.syncFailed;
						$syncStatus.css('color', '#ef4444').text(err);
						$progressLabel.text('Synkronisering stoppet med feil.');
						isSyncRunning = false;
						setSyncControlsDisabled(false);
						$syncSpinner.removeClass('is-active');
						return;
					}

					var d = response.data || {};
					if (d.session_id) {
						activeSessionId = d.session_id;
					}

					if (d.status === 'busy') {
						if (busyWaitCount < maxBusyWaits) {
							busyWaitCount++;
							$progressLabel.text(d.message || 'Forrige deljobb pågår fortsatt — venter...');
							setTimeout(stepChunk, Math.max(1000, (parseInt(d.retry_after || 3, 10) * 1000)));
							return;
						}
						$syncStatus.css('color', '#ef4444').text('Forrige deljobb tok for lang tid. Prøv igjen om et øyeblikk.');
						$progressLabel.text('Synkronisering stoppet (tidsavbrudd i kø).');
						activeSessionId = '';
						isSyncRunning = false;
						setSyncControlsDisabled(false);
						$syncSpinner.removeClass('is-active');
						return;
					}
					busyWaitCount = 0;

					var totalFeeds = Math.max(1, parseInt(d.total_feeds || 1, 10));
					var feedIdx = Math.max(1, parseInt(d.feed_index || 1, 10));
					var pct = d.done ? 100 : Math.min(95, Math.round((((feedIdx - 1) + Math.min(0.9, (d.feed_offset || 0) / 3000)) / totalFeeds) * 100));
					if (pct < 8) pct = 8;

					$progressFill.css('width', pct + '%');
					if (d.done) {
						$progressLabel.text('Fullført (' + totalFeeds + ' av ' + totalFeeds + ' feeder)');
					} else {
						$progressLabel.text('Synkroniserer ' + (d.feed_name || 'feed') + ' (' + feedIdx + '/' + totalFeeds + ')...');
					}

					$progressCounters.text(
						'Skannet: ' + (d.scanned || 0) +
						' · Nye: ' + (d.inserted || 0) +
						' · Oppdatert: ' + (d.updated || 0) +
						' · Uendret: ' + (d.unchanged || 0) +
						' · Filtrert: ' + (d.skipped || 0) +
						' · Merket utsolgt: ' + (d.marked_out_of_stock || 0)
					);

					updateCatalogCounter(d.total_products);

					if (!d.done) {
						stepChunk();
						return;
					}

					isSyncRunning = false;
					setSyncControlsDisabled(false);
					$syncSpinner.removeClass('is-active');

					var finishMsg = 'Synkronisering fullført! Nye: ' + (d.inserted || 0) +
						', Oppdatert: ' + (d.updated || 0) +
						', Uendret: ' + (d.unchanged || 0) +
						(d.marked_out_of_stock ? (', Utsolgt: ' + d.marked_out_of_stock) : '');
					if (d.errors && d.errors.length) {
						finishMsg += ' (' + d.errors.length + ' feil)';
					}
					$syncStatus.css('color', (d.errors && d.errors.length) ? '#b45309' : '#16a34a').text(finishMsg);
					if (d.report) {
						updateLastReportBanner(d.report);
					}
				})
				.fail(function(xhr, status, error) {
					if (isSyncCancelled) return;
					var detailParts = [];
					if (xhr && xhr.status) {
						detailParts.push('HTTP ' + xhr.status);
					}
					if (status === 'timeout') {
						detailParts.push('tidsavbrudd');
					} else if (error) {
						detailParts.push(error);
					}
					var detail = detailParts.join(' · ');

					var isTransient = !xhr || !xhr.status || xhr.status === 0 || xhr.status >= 500 || status === 'timeout';
					if (retryCount < maxRetries && isTransient) {
						retryCount++;
						var backoffMs = ((status === 'timeout' && activeSessionId) ? 3000 : 1500) * retryCount;
						$progressLabel.text('Midlertidig feil' + (detail ? (' (' + detail + ')') : '') + ' – prøver på nytt (' + retryCount + '/' + maxRetries + ')...');
						setTimeout(stepChunk, backoffMs);
						return;
					}

					var errText = gaeAdminData.strings.syncFailed;
					if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
						errText = xhr.responseJSON.data.message;
					} else if (detail) {
						errText += ' (' + detail + ')';
					}
					$syncStatus.css('color', '#ef4444').text(errText);
					$progressLabel.text('Nettverks- eller serverfeil under synkronisering' + (detail ? (' (' + detail + ')') : '') + '.');
					activeSessionId = '';
					isSyncRunning = false;
					setSyncControlsDisabled(false);
					$syncSpinner.removeClass('is-active');
				});
			}

			stepChunk();
		}

		if ($syncBtn.length) {
			$syncBtn.on('click', function(e) {
				e.preventDefault();
				runChunkedSync('');
			});
		}

		$(document).on('click', '.gae-sync-single-feed-btn', function(e) {
			e.preventDefault();
			var $row = $(this).closest('.gae-feed-row');
			var slotIdx = parseInt($row.data('slot'), 10);
			var rawName = $.trim($row.find('.gae-feed-name-input').val());
			var networkName = $.trim($row.find('.gae-network-select').val()) || 'Adtraction';
			var targetName = rawName || (networkName + ' #' + (isNaN(slotIdx) ? 1 : (slotIdx + 1)));
			if (!$.trim($row.find('.gae-feed-url-input').val())) {
				$syncStatus.css('color', '#ef4444').text('Skriv inn en feed-URL før du synkroniserer.');
				return;
			}
			runChunkedSync(targetName);
		});

		if ($cancelSyncBtn.length) {
			$cancelSyncBtn.on('click', function(e) {
				e.preventDefault();
				if (!isSyncRunning) {
					$progressBox.slideUp(150);
					return;
				}
				isSyncCancelled = true;
				isSyncRunning = false;
				setSyncControlsDisabled(false);
				$syncSpinner.removeClass('is-active');
				$progressLabel.text('Synkronisering avbrutt.');
				$syncStatus.css('color', '#b45309').text('Synkronisering avbrutt av bruker.');

				if (activeSessionId) {
					$.post(gaeAdminData.ajaxUrl, {
						action: 'gae_sync_chunk',
						nonce: gaeAdminData.syncNonce,
						session_id: activeSessionId,
						cancel: 1
					});
					activeSessionId = '';
				}
			});
		}

		// Queue background sync (Action Scheduler / WP-Cron)
		if ($bgSyncBtn.length) {
			$bgSyncBtn.on('click', function(e) {
				e.preventDefault();
				if (isSyncRunning) return;
				$bgSyncBtn.prop('disabled', true);
				$syncSpinner.addClass('is-active');
				$syncStatus.css('color', '#475569').text('Legger synkronisering i bakgrunnskø...');

				$.ajax({
					url: gaeAdminData.ajaxUrl,
					type: 'POST',
					dataType: 'json',
					data: {
						action: 'gae_queue_background_sync',
						nonce: gaeAdminData.syncNonce
					}
				})
				.done(function(response) {
					if (response.success) {
						$syncStatus.css('color', '#16a34a').text(response.data.message);
					} else {
						$syncStatus.css('color', '#ef4444').text((response.data && response.data.message) ? response.data.message : 'Kunne ikke legge til bakgrunnsjobb.');
					}
				})
				.fail(function(xhr, status, error) {
					$syncStatus.css('color', '#ef4444').text('Feil ved køing: ' + error);
				})
				.always(function() {
					$bgSyncBtn.prop('disabled', false);
					$syncSpinner.removeClass('is-active');
				});
			});
		}

		// Dry-run feed preview panel
		function renderPreviewPanel(data) {
			$previewPanel.empty();
			var modeText = (data.mode === 'all') ? 'Alt utstyr (spesialist)' : 'Kun utvalgte kategorier';

			var $header = $('<div class="gae-preview-header"></div>');
			var $titleWrap = $('<div></div>');
			$titleWrap.append($('<h4></h4>').text('Forhåndsvisning: ' + (data.feed_name || 'Feed')));
			$titleWrap.append(
				$('<p class="gae-preview-meta"></p>').text(
					'Modus: ' + modeText +
					' · Skannet: ' + (data.scanned || 0) + (data.truncated ? '+' : '') +
					' · Passer filter: ' + (data.matched || 0) +
					' · Filtrert bort: ' + (data.skipped || 0)
				)
			);
			$header.append($titleWrap);

			var $closeBtn = $('<button type="button" class="button button-small">Lukk</button>');
			$closeBtn.on('click', function() {
				$previewPanel.slideUp(150);
			});
			$header.append($closeBtn);
			$previewPanel.append($header);

			if (data.categories && Object.keys(data.categories).length) {
				var $catsSec = $('<div class="gae-preview-section"></div>');
				$catsSec.append($('<strong></strong>').text('Kategorifordeling på matchende produkter:'));
				var $catsWrap = $('<div class="gae-preview-cats"></div>');
				Object.keys(data.categories).slice(0, 14).forEach(function(cat) {
					$catsWrap.append(
						$('<span class="gae-preview-cat-pill"></span>').text(cat + ' (' + data.categories[cat] + ')')
					);
				});
				$catsSec.append($catsWrap);
				$previewPanel.append($catsSec);
			}

			if (data.sample_titles && data.sample_titles.length) {
				var $sampSec = $('<div class="gae-preview-section"></div>');
				$sampSec.append($('<strong></strong>').text('Eksempler på produkter som vil importeres:'));
				var $ul = $('<ul class="gae-preview-samples"></ul>');
				data.sample_titles.forEach(function(item) {
					$ul.append(
						$('<li></li>').text(item.title + ' — ' + Math.round(item.price || 0) + ' kr (' + item.category + ')')
					);
				});
				$sampSec.append($ul);
				$previewPanel.append($sampSec);
			}

			if (data.skip_reasons && Object.keys(data.skip_reasons).length) {
				var $skipSec = $('<div class="gae-preview-section"></div>');
				$skipSec.append($('<strong></strong>').text('Vanligste grunner til bortfiltrering:'));
				var reasonsList = Object.keys(data.skip_reasons).slice(0, 4).map(function(r) {
					return r + ' (×' + data.skip_reasons[r] + ')';
				}).join(' · ');
				$skipSec.append($('<div class="gae-preview-skips"></div>').text(reasonsList));
				$previewPanel.append($skipSec);
			}

			$previewPanel.slideDown(150);
		}

		$(document).on('click', '.gae-preview-feed-btn', function(e) {
			e.preventDefault();
			var $btn = $(this);
			var $row = $btn.closest('.gae-feed-row');
			var url = $.trim($row.find('.gae-feed-url-input').val());
			var name = $.trim($row.find('.gae-feed-name-input').val()) || $.trim($row.find('.gae-network-select').val());
			var $result = $row.find('.gae-feed-test-result');

			if (!url) {
				$result.empty().append($('<span class="gae-badge-error"></span>').text('⚠ Skriv inn feed-URL først'));
				return;
			}

			$btn.prop('disabled', true);
			$result.html('<span class="spinner is-active" style="float:none; margin:0 4px 0 0; vertical-align:middle;"></span> <span style="color:#64748b;">Skannet test (skriver ingenting)...</span>');

			var postData = collectFilterPostData(name);
			postData.action = 'gae_preview_feed';
			postData.save_filters = 0;
			postData.url = url;
			postData.name = name;
			postData.network = $row.find('.gae-network-select').val();
			postData.mode = $row.find('.gae-mode-select').val();
			postData.keywords = $row.find('.gae-feed-keywords-input').val();

			$.ajax({
				url: gaeAdminData.ajaxUrl,
				type: 'POST',
				dataType: 'json',
				timeout: 120000,
				data: postData
			})
			.done(function(response) {
				if (response.success) {
					$result.empty().append(
						$('<span class="gae-badge-success"></span>').text('✓ Fant ' + (response.data.matched || 0) + ' matcher av ' + (response.data.scanned || 0) + ' skannet')
					);
					renderPreviewPanel(response.data);
				} else {
					var err = (response.data && response.data.message) ? response.data.message : 'Forhåndsvisning feilet';
					$result.empty().append($('<span class="gae-badge-error"></span>').text('⚠ ' + err));
				}
			})
			.fail(function(xhr, status, error) {
				$result.empty().append($('<span class="gae-badge-error"></span>').text('⚠ Forespørsel feilet (' + error + ')'));
			})
			.always(function() {
				$btn.prop('disabled', false);
			});
		});

		// 3. Clear All Synced Products Handler
		var $clearBtn = $('#gae-clear-products-btn');
		if ($clearBtn.length) {
			$clearBtn.on('click', function(e) {
				e.preventDefault();
				if (!confirm(gaeAdminData.strings.confirmClear)) {
					return;
				}

				$clearBtn.prop('disabled', true);
				$syncSpinner.addClass('is-active');
				$syncStatus.css('color', '#ef4444').text(gaeAdminData.strings.clearing);

				var totalDeleted = 0;

				function clearNextBatch() {
					$.ajax({
						url: gaeAdminData.ajaxUrl,
						type: 'POST',
						dataType: 'json',
						data: {
							action: 'gae_clear_all_products',
							nonce: gaeAdminData.syncNonce,
							batch_size: 150
						}
					})
					.done(function(response) {
						if (!response.success) {
							$syncStatus.css('color', '#ef4444').text((response.data && response.data.message) ? response.data.message : gaeAdminData.strings.clearFailed);
							$clearBtn.prop('disabled', false);
							$syncSpinner.removeClass('is-active');
							return;
						}
						var d = response.data || {};
						var batchDeleted = parseInt(d.deleted || 0, 10);
						totalDeleted += batchDeleted;
						if (!d.done && batchDeleted > 0) {
							$syncStatus.css('color', '#b45309').text('Sletter katalog... (' + totalDeleted + ' produkter fjernet)');
							clearNextBatch();
							return;
						}
						$syncStatus.css('color', '#16a34a').text('Katalog tømt! ' + totalDeleted + ' produkter ble fjernet.');
						$clearBtn.prop('disabled', false);
						$syncSpinner.removeClass('is-active');
						setTimeout(function() {
							window.location.reload();
						}, 1500);
					})
					.fail(function(xhr, status, error) {
						$syncStatus.css('color', '#ef4444').text('Error: ' + error);
						$clearBtn.prop('disabled', false);
						$syncSpinner.removeClass('is-active');
					});
				}

				clearNextBatch();
			});
		}

		// 4. Refresh AI Models from Google AI Studio or Anthropic Claude
		$('.gae-refresh-provider-models-btn, #gae-refresh-models-btn').each(function() {
			var $btn = $(this);
			if ($btn.data('gaeModelBound')) {
				return;
			}
			$btn.data('gaeModelBound', true);

			$btn.on('click', function(e) {
				e.preventDefault();

				if ($btn.prop('disabled')) {
					return;
				}

				var provider = $btn.data('provider') || 'gemini';
				var $modelsSpinner = $($btn.data('spinner') || '#gae-models-spinner');
				var $modelsStatus = $($btn.data('status') || '#gae-models-status');
				var $modelSelect = $($btn.data('select') || '#gae_ai_model_select');
				var $modelInput = $($btn.data('input') || '#gae_ai_model');

				$btn.prop('disabled', true);
				$modelsSpinner.addClass('is-active');
				$modelsStatus.css('color', '#475569').text(gaeAdminData.strings.fetchingModels);

				$.ajax({
					url: gaeAdminData.ajaxUrl,
					type: 'POST',
					dataType: 'json',
					data: {
						action: 'gae_refresh_gemini_models',
						provider: provider,
						nonce: gaeAdminData.refreshModelsNonce
					}
				})
				.done(function(response) {
					if (response.success && response.data.models) {
						var currentVal = $modelInput.val();
						var models = response.data.models;

						$modelSelect.empty();
						var matched = false;

						$.each(models, function(key, label) {
							var isSelected = (key === currentVal);
							if (isSelected) {
								matched = true;
							}
							$modelSelect.append(
								$('<option>', {
									value: key,
									text: label,
									selected: isSelected
								})
							);
						});

						$modelSelect.append(
							$('<option>', {
								value: 'custom',
								text: 'Custom Model Name...',
								selected: (!matched && currentVal !== '')
							})
						);

						$modelsStatus.css('color', '#16a34a').text(response.data.message || gaeAdminData.strings.fetchSuccess);
					} else {
						var errMsg = (response.data && response.data.message) ? response.data.message : gaeAdminData.strings.fetchFailed;
						$modelsStatus.css('color', '#ef4444').text(errMsg);
					}
				})
				.fail(function(xhr, status, error) {
					$modelsStatus.css('color', '#ef4444').text(gaeAdminData.strings.fetchFailed + ' (' + error + ')');
				})
				.always(function() {
					$btn.prop('disabled', false);
					$modelsSpinner.removeClass('is-active');
					setTimeout(function() {
						$modelsStatus.fadeOut(400, function() {
							$(this).text('').show();
						});
					}, 4000);
				});
			});
		});
	});
})(jQuery);
