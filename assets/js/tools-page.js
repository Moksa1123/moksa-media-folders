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

	// One-click migration buttons
	document.querySelectorAll( '.mkmf-btn-migrate' ).forEach( ( btn ) => {
		btn.addEventListener( 'click', () => {
			const source = btn.dataset.source;
			if ( ! source ) {
				return;
			}
			const origText = btn.textContent;
			btn.disabled = true;
			btn.textContent = i18n.migrating || 'Migrating…';

			apiRequest( '/import/run', 'POST', { source } )
				.then( ( data ) => {
					showNotice(
						format( i18n.migrateDone, [
							data.folders_created || 0,
							data.folders_reused || 0,
							data.assigned || 0,
						] ),
						'success'
					);
				} )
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
			const userBasedFolders = document.getElementById( 'mkmf-user-based-folders' );
			const deleteOnUninstall = document.getElementById( 'mkmf-delete-on-uninstall' );

			apiRequest( '/settings', 'POST', {
				default_upload_folder: defaultFolder ? Number( defaultFolder.value ) : 0,
				startup_folder_mode: startupModeSelect ? String( startupModeSelect.value ) : 'all',
				startup_folder_id: startupFolderId ? Number( startupFolderId.value ) : 0,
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
