<?php
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap mailster-custom-import-wrap">
	<div class="import-header-card">
		<h1 class="import-title">
			<span class="dashicons dashicons-database-import"></span>
			<?php esc_html_e( 'Mailster CSV Import (Custom)', 'mailster-import' ); ?>
		</h1>
		<p class="import-subtitle"><?php esc_html_e( 'Ein zuverlässiger, schneller und voll anpassbarer CSV-Importeur für deine Mailster-Abonnenten.', 'mailster-import' ); ?></p>
	</div>

	<!-- Wizard Steps Indicator -->
	<div class="wizard-steps-indicator">
		<div class="step-indicator active" id="indicator-1">
			<span class="step-num">1</span>
			<span class="step-text"><?php esc_html_e( 'Hochladen & Optionen', 'mailster-import' ); ?></span>
		</div>
		<div class="step-line"></div>
		<div class="step-indicator" id="indicator-2">
			<span class="step-num">2</span>
			<span class="step-text"><?php esc_html_e( 'Spalten zuordnen', 'mailster-import' ); ?></span>
		</div>
		<div class="step-line"></div>
		<div class="step-indicator" id="indicator-3">
			<span class="step-num">3</span>
			<span class="step-text"><?php esc_html_e( 'Importieren', 'mailster-import' ); ?></span>
		</div>
	</div>

	<div class="wizard-container">

		<!-- STEP 1: Upload & Configuration -->
		<div class="wizard-step-panel active" id="panel-upload">
			<form id="mailster-upload-form" method="post" enctype="multipart/form-data">
				<div class="wizard-grid">
					
					<!-- Left Column: Upload -->
					<div class="wizard-main-col">
						<div class="wizard-card upload-card">
							<div class="card-header">
								<h2><span class="dashicons dashicons-cloud-upload"></span> <?php esc_html_e( 'CSV-Datei auswählen', 'mailster-import' ); ?></h2>
							</div>
							<div class="card-body">
								<div class="drop-zone" id="csv-drop-zone">
									<span class="drop-zone-icon dashicons dashicons-upload"></span>
									<span class="drop-zone-text"><?php esc_html_e( 'Ziehe deine CSV-Datei hierher oder klicke zum Auswählen.', 'mailster-import' ); ?></span>
									<span class="drop-zone-subtext"><?php esc_html_e( 'Unterstützt .csv und .txt Dateien', 'mailster-import' ); ?></span>
									<input type="file" name="csv_file" id="csv_file" accept=".csv,.txt" style="display:none;">
								</div>
								<div class="selected-file-info" id="selected-file-info" style="display:none;">
									<span class="dashicons dashicons-media-text file-icon"></span>
									<div class="file-details">
										<span class="file-name" id="selected-file-name">filename.csv</span>
										<span class="file-size" id="selected-file-size">124 KB</span>
									</div>
									<button type="button" class="button button-link remove-file-btn" id="remove-file-btn">
										<span class="dashicons dashicons-no-alt"></span>
									</button>
								</div>
							</div>
						</div>

						<div class="wizard-card csv-settings-card">
							<div class="card-header">
								<h2><span class="dashicons dashicons-admin-generic"></span> <?php esc_html_e( 'Format-Einstellungen', 'mailster-import' ); ?></h2>
							</div>
							<div class="card-body grid-2">
								<div class="form-group">
									<label for="delimiter"><?php esc_html_e( 'Trennzeichen (Separator)', 'mailster-import' ); ?></label>
									<select name="delimiter" id="delimiter">
										<option value="auto" selected><?php esc_html_e( 'Automatisch erkennen (Empfohlen)', 'mailster-import' ); ?></option>
										<option value=";">Semicolon ( ; )</option>
										<option value=",">Comma ( , )</option>
										<option value="&#9;">Tabulator ( \t )</option>
										<option value="|">Pipe ( | )</option>
									</select>
								</div>

								<div class="form-group">
									<label for="encoding"><?php esc_html_e( 'Zeichenkodierung (Encoding)', 'mailster-import' ); ?></label>
									<select name="encoding" id="encoding">
										<option value="UTF-8" selected>UTF-8</option>
										<option value="ISO-8859-1">ISO-8859-1 (Latin-1)</option>
										<option value="Windows-1252">Windows-1252</option>
									</select>
								</div>

								<div class="form-group span-2">
									<label class="checkbox-label">
										<input type="checkbox" name="has_header" id="has_header" value="1" checked>
										<strong><?php esc_html_e( 'Erste Zeile enthält Spaltennamen (Header)', 'mailster-import' ); ?></strong>
									</label>
								</div>
							</div>
						</div>
					</div>

					<!-- Right Column: Lists, Tags, Options -->
					<div class="wizard-sidebar-col">
						<div class="wizard-card lists-card">
							<div class="card-header">
								<h2><span class="dashicons dashicons-category"></span> <?php esc_html_e( 'Zuordnen zu Listen', 'mailster-import' ); ?></h2>
							</div>
							<div class="card-body max-height-list">
								<?php if ( ! empty( $lists ) ) : ?>
									<div class="lists-checkboxes-grid">
										<?php foreach ( $lists as $list ) : ?>
											<label class="checkbox-label">
												<input type="checkbox" name="lists[]" value="<?php echo esc_attr( $list->ID ); ?>">
												<span>
													<?php echo esc_html( $list->name ); ?>
													<span class="list-count" style="color: var(--import-text-light); font-size: 12px; margin-left: 4px;">
														(<?php echo number_format_i18n( $list->subscribers ); ?>)
													</span>
												</span>
											</label>
										<?php endforeach; ?>
									</div>
								<?php else : ?>
									<p class="description"><?php esc_html_e( 'Keine Listen gefunden. Bitte erstelle zuerst eine Liste in Mailster.', 'mailster-import' ); ?></p>
								<?php endif; ?>
							</div>
						</div>

						<div class="wizard-card options-card">
							<div class="card-header">
								<h2><span class="dashicons dashicons-admin-users"></span> <?php esc_html_e( 'Import-Optionen', 'mailster-import' ); ?></h2>
							</div>
							<div class="card-body">
								<div class="form-group">
									<label for="tags"><?php esc_html_e( 'Tags zuweisen (Kommagetrennt)', 'mailster-import' ); ?></label>
									<input type="text" name="tags" id="tags" placeholder="z.B. Messe-2026, VIP, Newsletter">
								</div>

								<div class="form-group">
									<label><?php esc_html_e( 'Standard-Status für neue Kontakte', 'mailster-import' ); ?></label>
									<div class="radio-group">
										<label class="radio-label">
											<input type="radio" name="status" value="1" checked>
											<span><?php esc_html_e( 'Abonniert (Subscribed)', 'mailster-import' ); ?></span>
										</label>
										<label class="radio-label">
											<input type="radio" name="status" value="0">
											<span><?php esc_html_e( 'Ausstehend (Pending)', 'mailster-import' ); ?></span>
										</label>
										<label class="radio-label">
											<input type="radio" name="status" value="2">
											<span><?php esc_html_e( 'Abgemeldet (Unsubscribed)', 'mailster-import' ); ?></span>
										</label>
									</div>
								</div>

								<div class="form-group">
									<label><?php esc_html_e( 'Umgang mit Duplikaten', 'mailster-import' ); ?></label>
									<div class="radio-group">
										<label class="radio-label">
											<input type="radio" name="duplicates" value="merge" checked>
											<span><strong><?php esc_html_e( 'Zusammenführen (Merge)', 'mailster-import' ); ?></strong> - <?php esc_html_e( 'Aktualisiert übergebene Felder, behält bestehende Daten bei.', 'mailster-import' ); ?></span>
										</label>
										<label class="radio-label">
											<input type="radio" name="duplicates" value="overwrite">
											<span><strong><?php esc_html_e( 'Überschreiben (Overwrite)', 'mailster-import' ); ?></strong> - <?php esc_html_e( 'Ersetzt bestehende Felder und setzt Status/Listen neu auf.', 'mailster-import' ); ?></span>
										</label>
										<label class="radio-label">
											<input type="radio" name="duplicates" value="skip">
											<span><strong><?php esc_html_e( 'Überspringen (Skip)', 'mailster-import' ); ?></strong> - <?php esc_html_e( 'Ignoriert Zeile, wenn die E-Mail bereits existiert.', 'mailster-import' ); ?></span>
										</label>
									</div>
								</div>
							</div>
						</div>
					</div>

				</div>

				<div class="wizard-actions">
					<button type="submit" class="button button-primary button-hero btn-next-step" id="btn-upload-submit"><?php esc_html_e( 'Datei hochladen & analysieren', 'mailster-import' ); ?><span class="dashicons dashicons-arrow-right-alt"></span></button>
				</div>
			</form>
		</div>

		<!-- STEP 2: Column Mapping -->
		<div class="wizard-step-panel" id="panel-mapping">
			<div class="wizard-card mapping-card">
				<div class="card-header">
					<h2><span class="dashicons dashicons-index-card"></span> <?php esc_html_e( 'Spalten zu Mailster-Feldern zuordnen', 'mailster-import' ); ?></h2>
				</div>
				<div class="card-body">
					<p class="description"><?php esc_html_e( 'Ordne die Spalten deiner CSV-Datei den entsprechenden Feldern in Mailster zu. Die E-Mail-Spalte ist zwingend erforderlich.', 'mailster-import' ); ?></p>
					
					<div class="mapping-table-responsive">
						<table class="widefat striped mapping-table" id="mapping-table-el">
							<thead>
								<tr>
									<th><?php esc_html_e( 'CSV-Spaltenkopf', 'mailster-import' ); ?></th>
									<th><?php esc_html_e( 'Vorschau-Daten', 'mailster-import' ); ?></th>
									<th><?php esc_html_e( 'Mailster-Feld', 'mailster-import' ); ?></th>
								</tr>
							</thead>
							<tbody id="mapping-table-body">
								<!-- Rendered dynamically via JS -->
							</tbody>
						</table>
					</div>
				</div>
			</div>

			<div class="wizard-actions">
				<button type="button" class="button button-large btn-prev-step" id="btn-back-to-upload"><span class="dashicons dashicons-arrow-left-alt"></span><?php esc_html_e( 'Zurück', 'mailster-import' ); ?></button>
				<button type="button" class="button button-primary button-large btn-next-step" id="btn-start-import"><?php esc_html_e( 'Import starten', 'mailster-import' ); ?><span class="dashicons dashicons-arrow-right-alt"></span></button>
			</div>
		</div>

		<!-- STEP 3: Progress & Real-time Console -->
		<div class="wizard-step-panel" id="panel-progress">
			
			<div class="progress-stats-grid">
				<div class="stat-card stat-imported">
					<span class="stat-num" id="stat-val-imported">0</span>
					<span class="stat-label"><?php esc_html_e( 'Neu Importiert', 'mailster-import' ); ?></span>
				</div>
				<div class="stat-card stat-updated">
					<span class="stat-num" id="stat-val-updated">0</span>
					<span class="stat-label"><?php esc_html_e( 'Aktualisiert', 'mailster-import' ); ?></span>
				</div>
				<div class="stat-card stat-skipped">
					<span class="stat-num" id="stat-val-skipped">0</span>
					<span class="stat-label"><?php esc_html_e( 'Übersprungen', 'mailster-import' ); ?></span>
				</div>
				<div class="stat-card stat-errors">
					<span class="stat-num" id="stat-val-errors">0</span>
					<span class="stat-label"><?php esc_html_e( 'Fehler', 'mailster-import' ); ?></span>
				</div>
			</div>

			<div class="wizard-card progress-card">
				<div class="card-header flex-header">
					<h2><span class="dashicons dashicons-update animated-spin"></span> <span id="progress-card-title"><?php esc_html_e( 'Abonnenten werden importiert...', 'mailster-import' ); ?></span></h2>
					<span class="progress-percent-text" id="progress-percent-val">0%</span>
				</div>
				<div class="card-body">
					<div class="progress-bar-container">
						<div class="progress-bar-fill" id="progress-bar-fill-el"></div>
					</div>
					<div class="progress-meta">
						<span class="progress-ratio" id="progress-ratio-val">0 / 0</span>
						<span class="progress-speed" id="progress-speed-val"><?php esc_html_e( 'Berechne Geschwindigkeit...', 'mailster-import' ); ?></span>
						<span class="progress-eta" id="progress-eta-val"><?php esc_html_e( 'Berechne verbleibende Zeit...', 'mailster-import' ); ?></span>
					</div>
				</div>
			</div>

			<div class="wizard-card logs-card" id="logs-card-el" style="display:none;">
				<div class="card-header">
					<h2><span class="dashicons dashicons-clipboard"></span> <?php esc_html_e( 'Fehler- & Warnungsprotokoll', 'mailster-import' ); ?></h2>
				</div>
				<div class="card-body">
					<div class="console-log-box" id="console-log-box-el">
						<!-- Append errors here -->
					</div>
				</div>
			</div>

			<div class="wizard-actions text-center" id="progress-actions-el">
				<button type="button" class="button button-link-delete button-large" id="btn-cancel-import"><span class="dashicons dashicons-dismiss"></span><?php esc_html_e( 'Import abbrechen', 'mailster-import' ); ?></button>
			</div>

			<!-- Success Finish Area -->
			<div class="import-success-screen" id="import-success-screen-el" style="display:none;">
				<div class="success-icon-wrap">
					<span class="dashicons dashicons-yes-alt success-icon"></span>
				</div>
				<h2><?php esc_html_e( 'Import erfolgreich abgeschlossen!', 'mailster-import' ); ?></h2>
				<p class="success-message" id="success-summary-text">0 Abonnenten wurden verarbeitet.</p>

				<div class="wizard-actions justify-center mt-3">
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=newsletter&page=mailster_subscribers' ) ); ?>" class="button button-secondary button-large"><span class="dashicons dashicons-groups"></span><?php esc_html_e( 'Abonnenten anzeigen', 'mailster-import' ); ?></a>
					<button type="button" class="button button-primary button-large" id="btn-restart-import"><span class="dashicons dashicons-redo"></span><?php esc_html_e( 'Neuen Import starten', 'mailster-import' ); ?></button>
				</div>
			</div>

		</div>

	</div>
</div>
