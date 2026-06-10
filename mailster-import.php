<?php
/**
 * Plugin Name: Mailster CSV Import (Custom)
 * Description: Ein zuverlässiges, benutzerdefiniertes CSV-Import-Plugin für Mailster mit Listen-Zuordnung und elegantem AJAX-Fortschritt.
 * Version: 1.0.0
 * Author: Antigravity
 * Text Domain: mailster-import
 */

defined( 'ABSPATH' ) || exit;

class MailsterCustomImportPlugin {

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ) );
	}

	public function init() {
		// Verify Mailster is active
		if ( ! function_exists( 'mailster' ) ) {
			add_action( 'admin_notices', array( $this, 'mailster_missing_notice' ) );
			return;
		}

		add_action( 'admin_menu', array( $this, 'add_menu_page' ), 40 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		// AJAX handlers
		add_action( 'wp_ajax_mailster_custom_import_upload', array( $this, 'ajax_handle_upload' ) );
		add_action( 'wp_ajax_mailster_custom_import_start', array( $this, 'ajax_handle_start' ) );
		add_action( 'wp_ajax_mailster_custom_import_batch', array( $this, 'ajax_handle_batch' ) );
		add_action( 'wp_ajax_mailster_custom_import_cleanup', array( $this, 'ajax_handle_cleanup' ) );

		// Custom email validation hook
		add_filter( 'mailster_is_email', array( $this, 'filter_mailster_is_email' ), 10, 2 );
	}

	public function mailster_missing_notice() {
		echo '<div class="error"><p>' . esc_html__( 'Mailster CSV Import (Custom) benötigt das Mailster Newsletter Plugin!', 'mailster-import' ) . '</p></div>';
	}

	public function add_menu_page() {
		add_submenu_page(
			'edit.php?post_type=newsletter',
			__( 'CSV Import (Custom)', 'mailster-import' ),
			__( 'CSV Import (Custom)', 'mailster-import' ),
			'mailster_import_subscribers',
			'mailster_custom_import',
			array( $this, 'render_admin_page' )
		);
	}

	public function enqueue_assets( $hook ) {
		if ( 'newsletter_page_mailster_custom_import' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'mailster-custom-import-style',
			plugin_dir_url( __FILE__ ) . 'assets/style.css',
			array(),
			'1.0.0'
		);

		wp_enqueue_script(
			'mailster-custom-import-script',
			plugin_dir_url( __FILE__ ) . 'assets/script.js',
			array( 'jquery' ),
			'1.0.0',
			true
		);

		// Localize script with translations, custom fields, and lists
		$custom_fields_raw = mailster()->get_custom_fields();
		$custom_fields = array();
		foreach ( $custom_fields_raw as $key => $field ) {
			$custom_fields[ $key ] = $field['name'];
		}

		wp_localize_script(
			'mailster-custom-import-script',
			'mailsterImportData',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'mailster_custom_import_nonce' ),
				'customFields' => $custom_fields,
				'i18n'         => array(
					'uploadError'      => __( 'Fehler beim Hochladen der Datei.', 'mailster-import' ),
					'invalidFile'      => __( 'Ungültige Datei. Bitte lade eine CSV-Datei hoch.', 'mailster-import' ),
					'selectEmail'      => __( 'Bitte weise mindestens einer Spalte das Feld "E-Mail" zu.', 'mailster-import' ),
					'importComplete'   => __( 'Import abgeschlossen!', 'mailster-import' ),
					'importCancelled'  => __( 'Import abgebrochen.', 'mailster-import' ),
					'processing'       => __( 'Verarbeite...', 'mailster-import' ),
					'errorBatch'       => __( 'Fehler bei der Stapelverarbeitung.', 'mailster-import' ),
					'confirmCancel'    => __( 'Möchtest du den Import wirklich abbrechen?', 'mailster-import' ),
					'noListsSelected'  => __( 'Keine Listen ausgewählt. Die Abonnenten werden keiner Liste zugeordnet.', 'mailster-import' ),
				)
			)
		);
	}

	public function render_admin_page() {
		// Check capabilities
		if ( ! current_user_can( 'mailster_import_subscribers' ) ) {
			wp_die( esc_html__( 'Du hast keine Berechtigung, Abonnenten zu importieren.', 'mailster-import' ) );
		}

		// Fetch lists
		$lists = mailster( 'lists' )->get( null, null, true );
		$tags  = mailster( 'tags' )->get();

		include plugin_dir_path( __FILE__ ) . 'views/admin-page.php';
	}

	// Helper: Get secure temp folder
	private function get_temp_dir() {
		$upload_dir = wp_upload_dir();
		$temp_dir = $upload_dir['basedir'] . '/mailster-import-temp';

		if ( ! file_exists( $temp_dir ) ) {
			wp_mkdir_p( $temp_dir );
			// Write security files
			file_put_contents( $temp_dir . '/.htaccess', "Deny from all\n<Files ~ \"^\">\nOrder allow,deny\nDeny from all\n</Files>" );
			file_put_contents( $temp_dir . '/index.html', '' );
		}

		return $temp_dir;
	}

	// Helper: Get delimiter
	private function detect_delimiter( $filepath ) {
		$file = fopen( $filepath, 'r' );
		if ( ! $file ) {
			return ';';
		}
		$first_line = fgets( $file );
		fclose( $file );

		$delimiters = array( ';', ',', "\t", '|' );
		$counts = array();
		foreach ( $delimiters as $delim ) {
			$counts[ $delim ] = substr_count( $first_line, $delim );
		}

		arsort( $counts );
		reset( $counts );
		$detected = key( $counts );

		return $counts[ $detected ] > 0 ? $detected : ';';
	}

	// Helper: Count rows
	private function count_rows( $filepath, $delimiter, $enclosure = '"' ) {
		$file = fopen( $filepath, 'r' );
		if ( ! $file ) {
			return 0;
		}
		$count = 0;
		while ( ( $row = fgetcsv( $file, 0, $delimiter, $enclosure ) ) !== false ) {
			// Skip empty lines
			if ( empty( $row ) || ( count( $row ) === 1 && empty( $row[0] ) ) ) {
				continue;
			}
			$count++;
		}
		fclose( $file );
		return $count;
	}

	private function log( $message ) {
		$log_file = plugin_dir_path( __FILE__ ) . 'mailster-import.log';
		$timestamp = date( 'Y-m-d H:i:s' );
		$formatted = "[{$timestamp}] {$message}\n";
		@error_log( $formatted, 3, $log_file );
	}

	public function filter_mailster_is_email( $valid, $email ) {
		if ( $valid ) {
			return $valid;
		}
		return $this->is_valid_email( $email );
	}

	private function unicode_trim( $string ) {
		if ( ! is_string( $string ) ) {
			return $string;
		}
		return preg_replace( '/^[\pZ\s]+|[\pZ\s]+$/u', '', $string );
	}

	private function is_valid_email( $email ) {
		$email = $this->unicode_trim( $email );
		if ( empty( $email ) ) {
			return false;
		}
		// Match localpart@domainpart supporting international unicode characters
		return (bool) preg_match( '/^[^\s@]+@[^\s@]+\.[^\s@]+$/u', $email );
	}

	/**
	 * AJAX: Handle File Upload & Parsing first few rows
	 */
	public function ajax_handle_upload() {
		check_ajax_referer( 'mailster_custom_import_nonce', 'nonce' );

		if ( ! current_user_can( 'mailster_import_subscribers' ) ) {
			$this->log( 'Upload fehlgeschlagen: Berechtigung verweigert.' );
			wp_send_json_error( array( 'message' => __( 'Berechtigung verweigert.', 'mailster-import' ) ) );
		}

		if ( empty( $_FILES['csv_file'] ) ) {
			$this->log( 'Upload fehlgeschlagen: Keine Datei empfangen.' );
			wp_send_json_error( array( 'message' => __( 'Keine Datei empfangen.', 'mailster-import' ) ) );
		}

		$file = $_FILES['csv_file'];
		if ( $file['error'] !== UPLOAD_ERR_OK ) {
			$this->log( 'Upload-Fehlercode: ' . $file['error'] );
			wp_send_json_error( array( 'message' => __( 'Fehler beim Hochladen der Datei.', 'mailster-import' ) ) );
		}

		// Validate extension
		$ext = pathinfo( $file['name'], PATHINFO_EXTENSION );
		if ( strtolower( $ext ) !== 'csv' && strtolower( $ext ) !== 'txt' ) {
			$this->log( 'Upload fehlgeschlagen: Ungültige Dateiendung (' . $ext . ')' );
			wp_send_json_error( array( 'message' => __( 'Bitte lade eine gültige CSV- oder TXT-Datei hoch.', 'mailster-import' ) ) );
		}

		$temp_dir = $this->get_temp_dir();
		$file_id = uniqid( 'import_', true );
		$dest_path = $temp_dir . '/' . $file_id . '.csv';

		if ( ! move_uploaded_file( $file['tmp_name'], $dest_path ) ) {
			$this->log( 'Upload fehlgeschlagen: move_uploaded_file fehlgeschlagen.' );
			wp_send_json_error( array( 'message' => __( 'Fehler beim Verschieben der temporären Datei.', 'mailster-import' ) ) );
		}

		// Detect config
		$input_delim = sanitize_text_field( $_POST['delimiter'] );
		$delimiter = ( 'auto' === $input_delim ) ? $this->detect_delimiter( $dest_path ) : $input_delim;
		$enclosure = '"';

		$encoding = sanitize_text_field( $_POST['encoding'] );

		// Parse sample rows (up to 6)
		$handle = fopen( $dest_path, 'r' );
		$sample_rows = array();
		$row_index = 0;
		while ( $row_index < 6 && ( $row = fgetcsv( $handle, 0, $delimiter, $enclosure ) ) !== false ) {
			// Skip empty lines
			if ( empty( $row ) || ( count( $row ) === 1 && empty( $row[0] ) ) ) {
				continue;
			}

			// Clean encoding if not UTF-8
			if ( 'UTF-8' !== $encoding ) {
				foreach ( $row as &$cell ) {
					$cell = mb_convert_encoding( $cell, 'UTF-8', $encoding );
				}
			} else {
				// Clean UTF-8 BOM if present on the first cell of the first line
				if ( 0 === $row_index && isset( $row[0] ) ) {
					$bom = pack( 'H*', 'EFBBBF' );
					$row[0] = preg_replace( "/^$bom/", '', $row[0] );
				}
			}

			$sample_rows[] = $row;
			$row_index++;
		}
		fclose( $handle );

		if ( empty( $sample_rows ) ) {
			@unlink( $dest_path );
			$this->log( 'Upload fehlgeschlagen: Datei ist leer.' );
			wp_send_json_error( array( 'message' => __( 'Die Datei scheint leer zu sein.', 'mailster-import' ) ) );
		}

		$has_header = ( '1' === $_POST['has_header'] );
		$headers = array();
		if ( $has_header ) {
			$headers = array_shift( $sample_rows );
		} else {
			// Generate dummy headers
			$col_count = count( $sample_rows[0] );
			for ( $i = 0; $i < $col_count; $i++ ) {
				$headers[] = sprintf( __( 'Spalte %d', 'mailster-import' ), $i + 1 );
			}
		}

		// Count total rows
		$total_rows = $this->count_rows( $dest_path, $delimiter, $enclosure );
		if ( $has_header && $total_rows > 0 ) {
			$total_rows--; // subtract header row
		}

		$this->log( "Datei erfolgreich hochgeladen. ID: {$file_id}, Spalten: " . count( $headers ) . ", Zeilen gesamt: {$total_rows}, Trennzeichen: '{$delimiter}', Zeichenkodierung: '{$encoding}'" );

		wp_send_json_success(
			array(
				'fileId'     => $file_id,
				'headers'    => $headers,
				'sampleRows' => $sample_rows,
				'totalRows'  => $total_rows,
				'delimiter'  => $delimiter,
			)
		);
	}

	/**
	 * AJAX: Start Import (Save config in a transient)
	 */
	public function ajax_handle_start() {
		check_ajax_referer( 'mailster_custom_import_nonce', 'nonce' );

		if ( ! current_user_can( 'mailster_import_subscribers' ) ) {
			$this->log( 'Import-Start fehlgeschlagen: Berechtigung verweigert.' );
			wp_send_json_error( array( 'message' => __( 'Berechtigung verweigert.', 'mailster-import' ) ) );
		}

		$file_id = sanitize_text_field( $_POST['fileId'] );
		$temp_dir = $this->get_temp_dir();
		$filepath = $temp_dir . '/' . $file_id . '.csv';

		if ( ! file_exists( $filepath ) ) {
			$this->log( "Import-Start fehlgeschlagen: Datei {$filepath} existiert nicht." );
			wp_send_json_error( array( 'message' => __( 'Importdatei nicht gefunden.', 'mailster-import' ) ) );
		}

		// Get mappings and options
		$mapping = isset( $_POST['mapping'] ) ? array_map( 'sanitize_text_field', $_POST['mapping'] ) : array();
		$lists   = isset( $_POST['lists'] ) ? array_map( 'intval', $_POST['lists'] ) : array();
		$tags    = isset( $_POST['tags'] ) ? sanitize_text_field( $_POST['tags'] ) : '';

		$status            = isset( $_POST['status'] ) ? intval( $_POST['status'] ) : 1;
		$duplicate_control = isset( $_POST['duplicates'] ) ? sanitize_text_field( $_POST['duplicates'] ) : 'merge';
		$encoding          = isset( $_POST['encoding'] ) ? sanitize_text_field( $_POST['encoding'] ) : 'UTF-8';
		$delimiter         = isset( $_POST['delimiter'] ) ? sanitize_text_field( $_POST['delimiter'] ) : ';';
		$has_header        = isset( $_POST['has_header'] ) && ( 'true' === $_POST['has_header'] );

		// Process tags
		$tag_ids = array();
		if ( ! empty( $tags ) ) {
			$tag_list = explode( ',', $tags );
			foreach ( $tag_list as $tname ) {
				$tname = trim( $tname );
				if ( empty( $tname ) ) {
					continue;
				}
				$tag_id = mailster( 'tags' )->get_by_name( $tname, 'ID' );
				if ( ! $tag_id ) {
					$tag_id = mailster( 'tags' )->add( $tname );
				}
				if ( ! is_wp_error( $tag_id ) && $tag_id ) {
					$tag_ids[] = $tag_id;
				}
			}
		}

		// Store in transient for 1 day
		$job_data = array(
			'file_id'    => $file_id,
			'filepath'   => $filepath,
			'mapping'    => $mapping,
			'lists'      => $lists,
			'tags'       => $tag_ids,
			'status'     => $status,
			'duplicates' => $duplicate_control,
			'encoding'   => $encoding,
			'delimiter'  => $delimiter,
			'has_header' => $has_header,
		);

		set_transient( 'mailster_custom_import_job_' . $file_id, $job_data, DAY_IN_SECONDS );

		$this->log( "Import-Job initialisiert. ID: {$file_id}, Duplikat-Regel: {$duplicate_control}, Listen: " . implode( ',', $lists ) );

		wp_send_json_success( array( 'jobId' => $file_id ) );
	}

	/**
	 * AJAX: Process batch of subscribers
	 */
	public function ajax_handle_batch() {
		check_ajax_referer( 'mailster_custom_import_nonce', 'nonce' );

		if ( ! current_user_can( 'mailster_import_subscribers' ) ) {
			wp_send_json_error( array( 'message' => __( 'Berechtigung verweigert.', 'mailster-import' ) ) );
		}

		$job_id = sanitize_text_field( $_POST['jobId'] );
		$offset = intval( $_POST['offset'] );
		$limit  = intval( $_POST['limit'] );

		$job_data = get_transient( 'mailster_custom_import_job_' . $job_id );
		if ( ! $job_data ) {
			$this->log( "Stapelverarbeitung fehlgeschlagen: Job-Daten für ID {$job_id} nicht gefunden (abgelaufen?)." );
			wp_send_json_error( array( 'message' => __( 'Job-Daten abgelaufen oder nicht gefunden.', 'mailster-import' ) ) );
		}

		$filepath   = $job_data['filepath'];
		$mapping    = $job_data['mapping'];
		$lists      = $job_data['lists'];
		$tags       = $job_data['tags'];
		$status     = $job_data['status'];
		$duplicates = $job_data['duplicates'];
		$encoding   = $job_data['encoding'];
		$delimiter  = $job_data['delimiter'];
		$has_header = $job_data['has_header'];

		if ( ! file_exists( $filepath ) ) {
			$this->log( "Stapelverarbeitung fehlgeschlagen: CSV-Datei unter {$filepath} existiert nicht mehr." );
			wp_send_json_error( array( 'message' => __( 'Importdatei nicht gefunden.', 'mailster-import' ) ) );
		}

		// Handle delimiter auto detection fallback
		if ( 'auto' === $delimiter ) {
			$delimiter = $this->detect_delimiter( $filepath );
			$this->log( "Automatische Trennzeichen-Erkennung für Stapel: '{$delimiter}'" );
		}

		// Enable bulk import optimizations in Mailster
		if ( ! defined( 'MAILSTER_DO_BULKIMPORT' ) ) {
			define( 'MAILSTER_DO_BULKIMPORT', true );
		}

		try {
			// Open file
			$handle = fopen( $filepath, 'r' );
			if ( ! $handle ) {
				$this->log( "Stapelverarbeitung fehlgeschlagen: Datei {$filepath} konnte nicht zum Lesen geöffnet werden." );
				wp_send_json_error( array( 'message' => __( 'Datei konnte nicht geöffnet werden.', 'mailster-import' ) ) );
			}

			// Skip header if we are starting or just navigate past it
			if ( $has_header ) {
				fgetcsv( $handle, 0, $delimiter );
			}

			// Skip to the offset
			$current_line = 0;
			while ( $current_line < $offset && ( fgetcsv( $handle, 0, $delimiter ) !== false ) ) {
				$current_line++;
			}

			// Process $limit items
			$processed = 0;
			$stats = array(
				'imported' => 0,
				'updated'  => 0,
				'skipped'  => 0,
				'errors'   => 0,
			);
			$error_log = array();

			while ( $processed < $limit && ( $row = fgetcsv( $handle, 0, $delimiter ) ) !== false ) {
				// Skip empty rows
				if ( empty( $row ) || ( count( $row ) === 1 && empty( $row[0] ) ) ) {
					continue;
				}

				$processed++;

				// Clean encoding if not UTF-8
				if ( 'UTF-8' !== $encoding ) {
					foreach ( $row as &$cell ) {
						$cell = mb_convert_encoding( $cell, 'UTF-8', $encoding );
					}
				}

				// Map variables
				$email = '';
				$firstname = '';
				$lastname = '';
				$custom_field_values = array();

				foreach ( $mapping as $col_idx => $field_key ) {
					if ( ! isset( $row[ $col_idx ] ) || '-1' === $field_key ) {
						continue;
					}

					$val = $this->unicode_trim( $row[ $col_idx ] );
					if ( is_null( $val ) ) {
						$val = '';
					}

					if ( 'email' === $field_key ) {
						$email = strtolower( $val );
					} elseif ( 'firstname' === $field_key ) {
						$firstname = $val;
					} elseif ( 'lastname' === $field_key ) {
						$lastname = $val;
					} elseif ( 'fullname' === $field_key ) {
						// Split full name
						$parts = explode( ' ', $val, 2 );
						$firstname = isset( $parts[0] ) ? $this->unicode_trim( $parts[0] ) : '';
						$lastname  = isset( $parts[1] ) ? $this->unicode_trim( $parts[1] ) : '';
					} else {
						// Custom fields
						$custom_field_values[ $field_key ] = $val;
					}
				}

				if ( empty( $email ) || ! $this->is_valid_email( $email ) ) {
					$stats['errors']++;
					$error_log[] = array(
						'email'  => empty( $email ) ? __( '[Leere E-Mail-Adresse]', 'mailster-import' ) : $email,
						'reason' => __( 'Ungültige E-Mail-Adresse.', 'mailster-import' )
					);
					continue;
				}

				// Assemble subscriber data
				$subscriber_data = array(
					'email'     => $email,
					'firstname' => $firstname,
					'lastname'  => $lastname,
					'status'    => $status,
					'referer'   => 'custom-import',
				);

				// Add custom fields
				foreach ( $custom_field_values as $key => $val ) {
					$subscriber_data[ $key ] = $val;
				}

				// Check if exists
				$exists = mailster( 'subscribers' )->get_by_mail( $email );

				$subscriber_id = null;
				$is_update = false;

				if ( $exists ) {
					if ( 'skip' === $duplicates ) {
						$stats['skipped']++;
						continue;
					}

					$subscriber_id = $exists->ID;
					$is_update = true;

					if ( 'merge' === $duplicates ) {
						// Merging: Update values that are provided, preserve current status unless mapping overrides it
						$subscriber_data['ID'] = $subscriber_id;
						// Preserve existing status for merge
						if ( ! in_array( 'status', $mapping ) ) {
							unset( $subscriber_data['status'] );
						}
						$result = mailster( 'subscribers' )->update( $subscriber_data, true, true );
					} else {
						// Overwrite
						$subscriber_data['ID'] = $subscriber_id;
						$result = mailster( 'subscribers' )->update( $subscriber_data, true, false );
					}
				} else {
					// Insert new
					$result = mailster( 'subscribers' )->add( $subscriber_data, false );
				}

				if ( is_wp_error( $result ) ) {
					$stats['errors']++;
					$error_log[] = array(
						'email'  => $email,
						'reason' => $result->get_error_message()
					);
					continue;
				}

				$subscriber_id = $result;

				// Assign lists & tags
				if ( $subscriber_id ) {
					// Assign lists
					if ( ! empty( $lists ) ) {
						$added = ( $status !== 0 ) ? time() : 0;
						if ( $is_update && 'overwrite' === $duplicates ) {
							// Unassign other lists first
							$current_lists = mailster( 'subscribers' )->get_lists( $subscriber_id, true );
							$to_remove = array_diff( $current_lists, $lists );
							mailster( 'subscribers' )->unassign_lists( $subscriber_id, $to_remove );
						}
						mailster( 'subscribers' )->assign_lists( $subscriber_id, $lists, false, $added );
					}

					// Assign tags
					if ( ! empty( $tags ) ) {
						if ( $is_update && 'overwrite' === $duplicates ) {
							mailster( 'subscribers' )->clear_tags( $subscriber_id );
						}
						mailster( 'subscribers' )->assign_tags( $subscriber_id, $tags );
					}

					if ( $is_update ) {
						$stats['updated']++;
					} else {
						$stats['imported']++;
					}
				}
			}

			fclose( $handle );

			$this->log( "Stapel verarbeitet. Offset: {$offset}, Verarbeitet: {$processed}, Neu: {$stats['imported']}, Updates: {$stats['updated']}, Übersprungen: {$stats['skipped']}, Fehler: {$stats['errors']}" );

			wp_send_json_success(
				array(
					'stats'     => $stats,
					'processed' => $processed,
					'errorsLog' => $error_log,
				)
			);
		} catch ( Throwable $e ) {
			$this->log( "Ausnahme während der Stapelverarbeitung (Offset: {$offset}): " . $e->getMessage() . " in Datei " . $e->getFile() . " Zeile " . $e->getLine() . "\n" . $e->getTraceAsString() );
			wp_send_json_error( array( 'message' => __( 'Schwerwiegender PHP-Fehler: ', 'mailster-import' ) . $e->getMessage() ) );
		}
	}

	/**
	 * AJAX: Cleanup job and files
	 */
	public function ajax_handle_cleanup() {
		check_ajax_referer( 'mailster_custom_import_nonce', 'nonce' );

		$job_id = sanitize_text_field( $_POST['jobId'] );
		$job_data = get_transient( 'mailster_custom_import_job_' . $job_id );

		if ( $job_data ) {
			$filepath = $job_data['filepath'];
			if ( file_exists( $filepath ) ) {
				@unlink( $filepath );
			}
			delete_transient( 'mailster_custom_import_job_' . $job_id );
			$this->log( "Cleanup abgeschlossen für ID: {$job_id}" );
		}

		wp_send_json_success();
	}
}

// Start
MailsterCustomImportPlugin::get_instance();

