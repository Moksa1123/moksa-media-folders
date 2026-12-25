/* global mkmfToolsConfig */
( function ( window, document ) {
	'use strict';

	if ( typeof window.mkmfToolsConfig === 'undefined' ) {
		return;
	}

	const config = window.mkmfToolsConfig;
	const i18n = config.i18n || {};
	const noticeEl = document.getElementById( 'mkmf-tools-notice' );

	function showNotice( message, type ) {
		if ( ! noticeEl ) {
			return;
		}
		noticeEl.hidden = false;
		noticeEl.className = 'mkmf-tools-notice ' + ( type === 'error' ? 'is-error' : 'is-success' );
		noticeEl.textContent = message;
		noticeEl.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
	}

	function apiRequest( path, method, body ) {
		const options = {
			method: method || 'GET',
			credentials: 'same-origin',
			headers: {
				'X-WP-Nonce': config.nonce,
			},
		};
		if ( body !== undefined ) {
			options.headers[ 'Content-Type' ] = 'application/json';
			options.body = JSON.stringify( body );
		}
		return window.fetch( config.restUrl + path, options ).then( ( res ) =>
			res.text().then( ( raw ) => {
				let data = null;
				try {
					data = raw ? JSON.parse( raw ) : null;
				} catch ( e ) {
					data = null;
				}
				if ( ! res.ok ) {
					throw new Error( ( data && data.message ) || i18n.errorGeneric );
				}
				return data;
			} )
		);
	}

	function format( template, values ) {
		return String( template || '' ).replace( /%(\d+)\$[sd]/g, ( _, idx ) => {
			return String( values[ Number( idx ) - 1 ] ?? '' );
		} );
	}

	function updateStats( tree ) {
		if ( ! tree || ! tree.counts || ! Array.isArray( tree.flat ) ) {
			return;
		}
		const values = { folders: tree.flat.length, all: tree.counts.all, uncategorized: tree.counts.uncategorized };
		document.querySelectorAll( '.mkmf-stat-value' ).forEach( ( el ) => {
			el.textContent = String( values[ el.dataset.stat ] );
		} );
	}

	function addNoticeList( title, items, total, folded ) {
		if ( ! total ) {
			return;
		}
		const heading = document.createElement( folded ? 'summary' : 'p' );
		heading.textContent = title;
		const list = document.createElement( 'ul' );
		items.forEach( ( item ) => {
			const row = document.createElement( 'li' );
			row.textContent = typeof item === 'string' ? item : item.from + ' → ' + item.to;
			list.appendChild( row );
		} );
		if ( total > items.length ) {
			const more = document.createElement( 'li' );
			more.textContent = format( i18n.migrateMore, [ total - items.length ] );
			list.appendChild( more );
		}
		if ( folded ) {
			const details = document.createElement( 'details' );
			details.append( heading, list );
			noticeEl.append( details );
		} else {
			noticeEl.append( heading, list );
		}
	}

	function showImportResult( data ) {
		updateStats( data.tree );
		const imported = data.folders_created + data.folders_reused;
		const lines = [];
		if ( ! data.complete ) {
			lines.push( format( i18n.migratePartial, [ data.folders_total, imported ] ) );
		}
		lines.push( format( i18n.migrateDone, [ data.folders_created, data.folders_reused, data.assigned ] ) );
		if ( data.folders_unread ) {
			lines.push( format( i18n.migrateUnread, [ data.folders_unread ] ) );
		}
		if ( data.files_failed ) {
			lines.push( format( i18n.migrateFilesFailed, [ data.files_failed ] ) );
		}
		if ( data.folders_skipped ) {
			lines.push( format( i18n.migrateSkipped, [ data.folders_skipped, data.files_skipped ] ) );
		}
		if ( data.files_kept ) {
			lines.push( format( i18n.migrateKept, [ data.files_kept ] ) );
		}
		if ( data.files_multiple ) {
			lines.push( format( i18n.migrateMultiple, [ data.files_multiple ] ) );
		}
		if ( data.files_missing ) {
			lines.push( format( i18n.migrateMissing, [ data.files_missing ] ) );
		}
		// An incomplete import has to be run again, for which the other plugin may have to stay active.
		if ( data.complete && data.source_active ) {
			lines.push( i18n.migrateDeactivate );
		}
		showNotice( '', data.complete ? 'success' : 'error' );
		if ( ! noticeEl ) {
			return;
		}
		lines.forEach( ( text ) => {
			const line = document.createElement( 'p' );
			line.textContent = text;
			noticeEl.appendChild( line );
		} );
		addNoticeList( i18n.migrateFailed, data.details.failed, data.folders_failed );
		addNoticeList( i18n.migrateRelocated, data.details.relocated, data.folders_relocated );
		addNoticeList( i18n.migrateOrphaned, data.details.orphaned, data.folders_orphaned );
		addNoticeList( i18n.migrateUnsupported, data.details.unsupported, data.folders_unsupported );
		addNoticeList( i18n.migrateMultipleList, data.details.multiple, data.files_multiple, true );
	}

	// A large library is imported in several requests. "last" is the progress after the request before,
	// "same" how often it has not changed.
	function runImport( btn, body, last, same ) {
		return apiRequest( '/import/run', 'POST', body ).then(
			( data ) => {
				if ( ! data || data.done !== false ) {
					return data;
				}
				const progress = data.folders_done + '/' + data.files_done;
				const unchanged = progress === last ? same + 1 : 0;
				if ( unchanged >= 2 ) {
					throw new Error( i18n.migrateStopped );
				}
				btn.textContent = data.files_done
					? format( i18n.migrateFiles, [ data.files_done, data.files_total ] )
					: format( i18n.migrateFolders, [ data.folders_done, data.folders_total ] );
				return runImport( btn, { ...body, run: data.run }, progress, unchanged );
			},
			( err ) => {
				throw last ? new Error( i18n.migrateStopped + ' ' + ( err.message || '' ) ) : err;
			}
		);
	}

	document.querySelectorAll( '.mkmf-personal' ).forEach( ( box ) => {
		const btn = document.querySelector( '.mkmf-btn-migrate[data-source="' + box.dataset.source + '"]' );
		const update = () => {
			btn.disabled = ! box.querySelector( 'input:checked' );
		};
		// The browser restores a former choice when the page is reloaded.
		update();
		box.addEventListener( 'change', update );
	} );

	// Import buttons
	document.querySelectorAll( '.mkmf-btn-migrate' ).forEach( ( btn ) => {
		btn.addEventListener( 'click', () => {
			const source = btn.dataset.source;
			if ( ! source ) {
				return;
			}
			const choice = document.querySelector( '.mkmf-personal[data-source="' + source + '"] input:checked' );
			const body = choice ? { source, personal: choice.value } : { source };
			const origText = btn.textContent;
			btn.disabled = true;
			btn.textContent = i18n.migrating || 'Importing…';

			runImport( btn, body, '', 0 )
				.then( showImportResult )
				.catch( ( err ) => {
					showNotice( err.message || i18n.errorGeneric, 'error' );
				} )
				.finally( () => {
					btn.disabled = false;
					btn.textContent = origText;
				} );
		} );
	} );

	// JSON Export
	const exportBtn = document.getElementById( 'mkmf-btn-export' );
	if ( exportBtn ) {
		exportBtn.addEventListener( 'click', () => {
			const orig = exportBtn.textContent;
			exportBtn.disabled = true;
			exportBtn.textContent = i18n.exporting || 'Exporting…';

			apiRequest( '/export', 'GET' )
				.then( ( data ) => {
					const blob = new window.Blob( [ JSON.stringify( data, null, 2 ) ], {
						type: 'application/json',
					} );
					const url = window.URL.createObjectURL( blob );
					const a = document.createElement( 'a' );
					a.href = url;
					a.download = 'moksa-media-folders-' + new Date().toISOString().slice( 0, 10 ) + '.json';
					document.body.appendChild( a );
					a.click();
					a.remove();
					window.URL.revokeObjectURL( url );
				} )
				.catch( ( err ) => showNotice( err.message || i18n.errorGeneric, 'error' ) )
				.finally( () => {
					exportBtn.disabled = false;
					exportBtn.textContent = orig;
				} );
		} );
	}

	// JSON Import
	const fileInput = document.getElementById( 'mkmf-import-file' );
	const importBtn = document.getElementById( 'mkmf-btn-import' );
	if ( fileInput && importBtn ) {
		fileInput.addEventListener( 'change', () => {
			importBtn.disabled = ! fileInput.files || fileInput.files.length === 0;
		} );

		importBtn.addEventListener( 'click', () => {
			if ( ! fileInput.files || ! fileInput.files[ 0 ] ) {
				return;
			}
			const reader = new window.FileReader();
			reader.onload = () => {
				let parsed;
				try {
					parsed = JSON.parse( String( reader.result || '' ) );
				} catch ( e ) {
					showNotice( i18n.invalidJson, 'error' );
					return;
				}
				const orig = importBtn.textContent;
				importBtn.disabled = true;
				importBtn.textContent = i18n.importing || 'Importing…';

				apiRequest( '/import/json', 'POST', parsed )
					.then( ( data ) => {
						updateStats( data.tree );
						showNotice(
							format( i18n.importDone, [
								data.folders_created || 0,
								data.matched_by_path || 0,
								data.matched_by_sha1 || 0,
								data.matched_by_id || 0,
								data.unmatched || 0,
							] ),
							'success'
						);
					} )
					.catch( ( err ) => showNotice( err.message || i18n.errorGeneric, 'error' ) )
					.finally( () => {
						importBtn.disabled = false;
						importBtn.textContent = orig;
					} );
			};
			reader.readAsText( fileInput.files[ 0 ] );
		} );
	}

	// Settings Save
	const settingsForm = document.getElementById( 'mkmf-settings-form' );
	const startupModeSelect = document.getElementById( 'mkmf-startup-folder-mode' );
	const startupFolderWrap = document.getElementById( 'mkmf-startup-folder-wrap' );
	if ( startupModeSelect && startupFolderWrap ) {
		startupModeSelect.addEventListener( 'change', () => {
			startupFolderWrap.hidden = startupModeSelect.value !== 'specific';
		} );
	}
	if ( settingsForm ) {
		settingsForm.addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			const defaultFolder = document.getElementById( 'mkmf-default-upload-folder' );
			const startupFolderId = document.getElementById( 'mkmf-startup-folder-id' );
			const folderCountMode = document.getElementById( 'mkmf-folder-count-mode' );
			const userBasedFolders = document.getElementById( 'mkmf-user-based-folders' );
			const deleteOnUninstall = document.getElementById( 'mkmf-delete-on-uninstall' );

			apiRequest( '/settings', 'POST', {
				default_upload_folder: defaultFolder ? Number( defaultFolder.value ) : 0,
				startup_folder_mode: startupModeSelect ? String( startupModeSelect.value ) : 'all',
				startup_folder_id: startupFolderId ? Number( startupFolderId.value ) : 0,
				folder_count_mode: folderCountMode ? String( folderCountMode.value ) : 'direct',
				user_based_folders: userBasedFolders ? Boolean( userBasedFolders.checked ) : false,
				delete_data_on_uninstall: deleteOnUninstall ? Boolean( deleteOnUninstall.checked ) : false,
			} )
				.then( () => showNotice( i18n.settingsSaved, 'success' ) )
				.catch( ( err ) => showNotice( err.message || i18n.errorGeneric, 'error' ) );
		} );
	}

	// Copy code snippets
	document.querySelectorAll( '.mkmf-btn-copy' ).forEach( ( btn ) => {
		btn.addEventListener( 'click', () => {
			const target = document.getElementById( btn.dataset.copyTarget );
			if ( ! target ) {
				return;
			}
			const text = target.textContent || '';
			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( text ).then( () => {
					btn.textContent = i18n.copied || 'Copied!';
					window.setTimeout( () => {
						btn.textContent = i18n.copy || 'Copy';
					}, 1600 );
				} );
			}
		} );
	} );
} )( window, document );
