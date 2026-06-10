jQuery(document).ready(function($) {
	// Import state variables
	let csvFile = null;
	let fileId = null;
	let totalRows = 0;
	let processedRows = 0;
	let stats = {
		imported: 0,
		updated: 0,
		skipped: 0,
		errors: 0
	};
	let isImportRunning = false;
	let isImportPaused = false;
	let isCancelled = false;
	let startTime = null;
	let batchLimit = 100; // Subscribers per AJAX call

	// 1. Drag & Drop File Zone Handlers
	const $dropZone = $('#csv-drop-zone');
	const $fileInput = $('#csv-file');
	const $fileInfo = $('#selected-file-info');
	const $fileName = $('#selected-file-name');
	const $fileSize = $('#selected-file-size');
	const $removeFileBtn = $('#remove-file-btn');
	const $uploadForm = $('#mailster-upload-form');

	// Trigger file selection on click
	$dropZone.on('click', function() {
		$('#csv_file').trigger('click');
	});

	// Handle file input selection
	$(document).on('change', '#csv_file', function(e) {
		if (e.target.files.length > 0) {
			handleFileSelection(e.target.files[0]);
		}
	});

	// Drag effects
	$dropZone.on('dragover', function(e) {
		e.preventDefault();
		e.stopPropagation();
		$(this).addClass('dragover');
	});

	$dropZone.on('dragleave', function(e) {
		e.preventDefault();
		e.stopPropagation();
		$(this).removeClass('dragover');
	});

	$dropZone.on('drop', function(e) {
		e.preventDefault();
		e.stopPropagation();
		$(this).removeClass('dragover');
		const files = e.originalEvent.dataTransfer.files;
		if (files.length > 0) {
			handleFileSelection(files[0]);
		}
	});

	function handleFileSelection(file) {
		const ext = file.name.split('.').pop().toLowerCase();
		if (ext !== 'csv' && ext !== 'txt') {
			alert(mailsterImportData.i18n.invalidFile);
			return;
		}

		csvFile = file;
		$fileName.text(file.name);
		$fileSize.text(formatFileSize(file.size));
		
		$dropZone.hide();
		$fileInfo.show();
	}

	$removeFileBtn.on('click', function(e) {
		e.stopPropagation();
		csvFile = null;
		$('#csv_file').val('');
		$fileInfo.hide();
		$dropZone.show();
	});

	function formatFileSize(bytes) {
		if (bytes === 0) return '0 Bytes';
		const k = 1024;
		const sizes = ['Bytes', 'KB', 'MB', 'GB'];
		const i = Math.floor(Math.log(bytes) / Math.log(k));
		return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
	}

	// 2. Step 1 Submit: File Upload & Parse Preview
	$uploadForm.on('submit', function(e) {
		e.preventDefault();

		if (!csvFile) {
			alert(mailsterImportData.i18n.invalidFile);
			return;
		}

		const $submitBtn = $('#btn-upload-submit');
		const originalBtnHtml = $submitBtn.html();
		
		$submitBtn.prop('disabled', true).html('<span class="dashicons dashicons-update animated-spin"></span> ' + mailsterImportData.i18n.processing);

		const formData = new FormData();
		formData.append('action', 'mailster_custom_import_upload');
		formData.append('nonce', mailsterImportData.nonce);
		formData.append('csv_file', csvFile);
		formData.append('delimiter', $('#delimiter').val());
		formData.append('encoding', $('#encoding').val());
		formData.append('has_header', $('#has_header').is(':checked') ? '1' : '0');

		$.ajax({
			url: mailsterImportData.ajaxUrl,
			type: 'POST',
			data: formData,
			processData: false,
			contentType: false,
			success: function(response) {
				$submitBtn.prop('disabled', false).html(originalBtnHtml);
				
				if (response.success) {
					fileId = response.data.fileId;
					totalRows = response.data.totalRows;
					renderMappingTable(response.data.headers, response.data.sampleRows);
					goToStep(2);
				} else {
					alert(response.data.message || mailsterImportData.i18n.uploadError);
				}
			},
			error: function() {
				$submitBtn.prop('disabled', false).html(originalBtnHtml);
				alert(mailsterImportData.i18n.uploadError);
			}
		});
	});

	// 3. Step 2: Render & Manage Column Mappings
	function renderMappingTable(headers, sampleRows) {
		const $tbody = $('#mapping-table-body');
		$tbody.empty();

		headers.forEach(function(headerName, colIdx) {
			// Get preview cells for this column
			const previews = [];
			sampleRows.forEach(function(row) {
				if (row && row[colIdx] !== undefined) {
					previews.push(row[colIdx]);
				}
			});

			let previewHtml = '';
			previews.slice(0, 3).forEach(function(val) {
				if (val !== '') {
					previewHtml += `<span class="preview-badge" title="${escapeHtml(val)}">${escapeHtml(val)}</span>`;
				}
			});

			// Generate select dropdown
			let selectHtml = `<div class="field-select-wrap">
				<select name="mapping[${colIdx}]" class="mapping-selector" data-index="${colIdx}">
					<option value="-1">${escapeHtml('-- Spalte ignorieren --')}</option>
					<optgroup label="Basis-Felder">
						<option value="email">E-Mail</option>
						<option value="firstname">Vorname (First Name)</option>
						<option value="lastname">Nachname (Last Name)</option>
						<option value="fullname">Vollständiger Name</option>
					</optgroup>
					<optgroup label="Custom Fields">`;
			
			// Custom fields loop
			for (const [key, name] of Object.entries(mailsterImportData.customFields)) {
				selectHtml += `<option value="${escapeHtml(key)}">${escapeHtml(name)}</option>`;
			}

			selectHtml += `</optgroup></select></div>`;

			const $tr = $(`
				<tr>
					<td><strong>${escapeHtml(headerName)}</strong></td>
					<td><div class="preview-values-list">${previewHtml}</div></td>
					<td>${selectHtml}</td>
				</tr>
			`);

			$tbody.append($tr);

			// Smart auto-mapping prediction based on header names
			const normalized = headerName.toLowerCase().replace(/[^a-z0-9]/g, '');
			const $select = $tr.find('.mapping-selector');

			if (normalized.includes('email') || normalized === 'mail' || normalized === 'emailadresse') {
				$select.val('email').addClass('mapped-email');
			} else if (normalized.includes('vorname') || normalized.includes('firstname') || normalized === 'fname') {
				$select.val('firstname').addClass('mapped-field');
			} else if (normalized.includes('nachname') || normalized.includes('lastname') || normalized === 'lname') {
				$select.val('lastname').addClass('mapped-field');
			} else if (normalized === 'name' || normalized.includes('fullname') || normalized.includes('gesamtname')) {
				$select.val('fullname').addClass('mapped-field');
			} else {
				// Try match custom fields keys or names
				for (const [key, name] of Object.entries(mailsterImportData.customFields)) {
					const keyNorm = key.toLowerCase();
					const nameNorm = name.toLowerCase().replace(/[^a-z0-9]/g, '');
					if (normalized === keyNorm || normalized === nameNorm || normalized.includes(keyNorm) || normalized.includes(nameNorm)) {
						$select.val(key).addClass('mapped-field');
						break;
					}
				}
			}
		});
	}

	// Update selector styling based on mapping
	$(document).on('change', '.mapping-selector', function() {
		const val = $(this).val();
		$(this).removeClass('mapped-email mapped-field');
		if (val === 'email') {
			$(this).addClass('mapped-email');
		} else if (val !== '-1') {
			$(this).addClass('mapped-field');
		}
	});

	// Escape HTML utility
	function escapeHtml(string) {
		return String(string).replace(/[&<>"']/g, function(s) {
			return {
				'&': '&amp;',
				'<': '&lt;',
				'>': '&gt;',
				'"': '&quot;',
				"'": '&#39;'
			}[s];
		});
	}

	// Back to Step 1 Button
	$('#btn-back-to-upload').on('click', function() {
		goToStep(1);
	});

	// 4. Start Import Trigger
	$('#btn-start-import').on('click', function() {
		// Verify email column exists
		let hasEmailMapping = false;
		const mapping = [];
		
		$('.mapping-selector').each(function() {
			const idx = $(this).data('index');
			const val = $(this).val();
			mapping[idx] = val;
			if (val === 'email') {
				hasEmailMapping = true;
			}
		});

		if (!hasEmailMapping) {
			alert(mailsterImportData.i18n.selectEmail);
			return;
		}

		// Gather options
		const lists = [];
		$('input[name="lists[]"]:checked').each(function() {
			lists.push($(this).val());
		});

		if (lists.length === 0) {
			if (!confirm(mailsterImportData.i18n.noListsSelected)) {
				return;
			}
		}

		const tags = $('#tags').val();
		const status = $('input[name="status"]:checked').val();
		const duplicates = $('input[name="duplicates"]:checked').val();

		const startData = {
			action: 'mailster_custom_import_start',
			nonce: mailsterImportData.nonce,
			fileId: fileId,
			mapping: mapping,
			lists: lists,
			tags: tags,
			status: status,
			duplicates: duplicates,
			encoding: $('#encoding').val(),
			delimiter: $('#delimiter').val(),
			has_header: $('#has_header').is(':checked') ? 'true' : 'false'
		};

		const $startBtn = $(this);
		$startBtn.prop('disabled', true);

		$.ajax({
			url: mailsterImportData.ajaxUrl,
			type: 'POST',
			data: startData,
			success: function(response) {
				$startBtn.prop('disabled', false);
				if (response.success) {
					// Setup stats
					processedRows = 0;
					stats = { imported: 0, updated: 0, skipped: 0, errors: 0 };
					isImportRunning = true;
					isCancelled = false;
					startTime = new Date();
					
					updateStatsDisplay();
					goToStep(3);

					// Start loop
					runBatch(0);
				} else {
					alert(response.data.message || 'Fehler beim Initialisieren.');
				}
			},
			error: function() {
				$startBtn.prop('disabled', false);
				alert('Server-Fehler.');
			}
		});
	});

	// 5. AJAX Batch Loop Controller
	function runBatch(offset) {
		if (isCancelled || !isImportRunning) {
			return;
		}

		$.ajax({
			url: mailsterImportData.ajaxUrl,
			type: 'POST',
			data: {
				action: 'mailster_custom_import_batch',
				nonce: mailsterImportData.nonce,
				jobId: fileId,
				offset: offset,
				limit: batchLimit
			},
			success: function(response) {
				if (response.success) {
					const batchStats = response.data.stats;
					const processed = response.data.processed;

					stats.imported += batchStats.imported;
					stats.updated += batchStats.updated;
					stats.skipped += batchStats.skipped;
					stats.errors += batchStats.errors;
					
					processedRows += processed;

					updateStatsDisplay();

					// Add logs
					if (response.data.errorsLog && response.data.errorsLog.length > 0) {
						appendLogs(response.data.errorsLog);
					}

					if (processed < batchLimit || processedRows >= totalRows) {
						// Finished!
						finishImport();
					} else {
						// Continue next batch
						runBatch(offset + processed);
					}
				} else {
					// Batch error, show in console and stop
					appendSingleLog('', (response.data && response.data.message) ? response.data.message : mailsterImportData.i18n.errorBatch, true);
					stopImportWithError();
				}
			},
			error: function(xhr, status, error) {
				let errorMsg = mailsterImportData.i18n.errorBatch;
				if (xhr.status) {
					errorMsg += ' (HTTP ' + xhr.status + ': ' + xhr.statusText + ')';
				}
				if (xhr.responseText) {
					const cleanText = xhr.responseText.replace(/<[^>]*>/g, '').trim().substring(0, 200);
					errorMsg += ' - Server-Antwort: ' + cleanText;
				} else if (error) {
					errorMsg += ' - Details: ' + error;
				}
				appendSingleLog('', errorMsg, true);
				stopImportWithError();
			}
		});
	}

	function updateStatsDisplay() {
		// Count numbers
		$('#stat-val-imported').text(stats.imported);
		$('#stat-val-updated').text(stats.updated);
		$('#stat-val-skipped').text(stats.skipped);
		$('#stat-val-errors').text(stats.errors);

		// Calculate progress percent
		let pct = 0;
		if (totalRows > 0) {
			pct = Math.min(100, Math.round((processedRows / totalRows) * 100));
		}
		
		$('#progress-percent-val').text(pct + '%');
		$('#progress-bar-fill-el').css('width', pct + '%');
		$('#progress-ratio-val').text(processedRows + ' / ' + totalRows);

		// Speed & ETA
		if (processedRows > 0 && startTime) {
			const elapsedMs = new Date() - startTime;
			const speedSec = (processedRows / (elapsedMs / 1000)).toFixed(1);
			$('#progress-speed-val').text(speedSec + ' Kontakte / Sek');

			const remainingRows = totalRows - processedRows;
			if (remainingRows > 0 && speedSec > 0) {
				const etaSec = Math.round(remainingRows / speedSec);
				$('#progress-eta-val').text('Verbleibend: ~' + formatTime(etaSec));
			} else {
				$('#progress-eta-val').text('Verbleibend: -');
			}
		}
	}

	function formatTime(seconds) {
		if (seconds < 60) return seconds + 's';
		const min = Math.floor(seconds / 60);
		const sec = seconds % 60;
		return min + 'm ' + sec + 's';
	}

	function appendLogs(logs) {
		$('#logs-card-el').show();
		const $box = $('#console-log-box-el');
		const timeStr = new Date().toLocaleTimeString();

		logs.forEach(function(log) {
			const row = `
				<div class="log-row">
					<span class="log-time">[${timeStr}]</span>
					<div class="log-msg-wrap">
						<span class="log-email">${escapeHtml(log.email)}</span>
						<span class="log-reason">&rarr; ${escapeHtml(log.reason)}</span>
					</div>
				</div>
			`;
			$box.append(row);
		});

		// Scroll to bottom
		$box.scrollTop($box[0].scrollHeight);
	}

	function appendSingleLog(email, reason, isError = false) {
		$('#logs-card-el').show();
		const $box = $('#console-log-box-el');
		const timeStr = new Date().toLocaleTimeString();

		const row = `
			<div class="log-row">
				<span class="log-time">[${timeStr}]</span>
				<div class="log-msg-wrap">
					${email ? `<span class="log-email">${escapeHtml(email)}</span>` : ''}
					<span class="log-reason ${isError ? 'text-error' : ''}">&rarr; ${escapeHtml(reason)}</span>
				</div>
			</div>
		`;
		$box.append(row);
		$box.scrollTop($box[0].scrollHeight);
	}

	// 6. Finishing and Cleanups
	function finishImport() {
		isImportRunning = false;
		$('#progress-card-title').text(mailsterImportData.i18n.importComplete);
		$('#progress-percent-val').text('100%');
		$('#progress-bar-fill-el').css('width', '100%');
		$('#progress-eta-val').text('Fertig!');
		$('#progress-actions-el').hide();

		// Cleanup file on server
		cleanupJob();

		// Show success card
		const totalProcessed = stats.imported + stats.updated + stats.skipped + stats.errors;
		$('#success-summary-text').html(`
			<strong>${stats.imported}</strong> Abonnenten neu importiert.<br>
			<strong>${stats.updated}</strong> Abonnenten aktualisiert.<br>
			<strong>${stats.skipped}</strong> Abonnenten übersprungen.<br>
			<strong>${stats.errors}</strong> Fehler aufgetreten.
		`);

		$('#import-success-screen-el').slideDown(450);
	}

	function stopImportWithError() {
		isImportRunning = false;
		$('#progress-card-title').text('Import fehlgeschlagen');
		$('#progress-actions-el').hide();
		cleanupJob();
	}

	function cleanupJob() {
		$.post(mailsterImportData.ajaxUrl, {
			action: 'mailster_custom_import_cleanup',
			nonce: mailsterImportData.nonce,
			jobId: fileId
		});
	}

	// Cancel Import Handler
	$('#btn-cancel-import').on('click', function() {
		if (confirm(mailsterImportData.i18n.confirmCancel)) {
			isCancelled = true;
			isImportRunning = false;
			cleanupJob();
			alert(mailsterImportData.i18n.importCancelled);
			goToStep(1);
			resetFormState();
		}
	});

	// Restart fresh import
	$('#btn-restart-import').on('click', function() {
		goToStep(1);
		resetFormState();
	});

	function resetFormState() {
		csvFile = null;
		fileId = null;
		totalRows = 0;
		processedRows = 0;
		stats = { imported: 0, updated: 0, skipped: 0, errors: 0 };
		isImportRunning = false;
		isCancelled = false;

		$('#csv_file').val('');
		$fileInfo.hide();
		$dropZone.show();
		$('#tags').val('');
		$('input[name="lists[]"]').prop('checked', false);
		$('#console-log-box-el').empty();
		$('#logs-card-el').hide();
		$('#import-success-screen-el').hide();
		$('#progress-actions-el').show();
	}

	// 7. Navigation Step Controller
	function goToStep(stepNum) {
		// Panel toggle
		$('.wizard-step-panel').removeClass('active');
		if (stepNum === 1) {
			$('#panel-upload').addClass('active');
			$('#indicator-1').removeClass('completed').addClass('active');
			$('#indicator-2, #indicator-3').removeClass('active completed');
			$('.step-line').removeClass('completed');
		} else if (stepNum === 2) {
			$('#panel-mapping').addClass('active');
			$('#indicator-1').addClass('completed').removeClass('active');
			$('#indicator-2').addClass('active').removeClass('completed');
			$('#indicator-3').removeClass('active completed');
			$('#indicator-1').next('.step-line').addClass('completed');
			$('#indicator-2').next('.step-line').removeClass('completed');
		} else if (stepNum === 3) {
			$('#panel-progress').addClass('active');
			$('#indicator-1, #indicator-2').addClass('completed').removeClass('active');
			$('#indicator-3').addClass('active').removeClass('completed');
			$('.step-line').addClass('completed');
		}
	}
});
