/* global wp, mkmfConfig, jQuery */
( function ( window, document ) {
	'use strict';

	if ( typeof window.mkmfConfig === 'undefined' ) {
		return;
	}

	const config = window.mkmfConfig;
	const i18n = config.i18n || {};

	const HEX_COLOR_RE = /^#[0-9a-fA-F]{6}$/;

	function isValidHexColor( value ) {
		return typeof value === 'string' && HEX_COLOR_RE.test( value );
	}

	const SVG_PATHS = {
		folder: [ { d: 'M2 5.5A2.5 2.5 0 0 1 4.5 3h3.172a2 2 0 0 1 1.414.586l1.328 1.328A1 1 0 0 0 11.121 5.2H15.5A2.5 2.5 0 0 1 18 7.7v6.8a2.5 2.5 0 0 1-2.5 2.5h-11A2.5 2.5 0 0 1 2 14.5v-9Z' } ],
		all: [ { d: 'M3 4.5A1.5 1.5 0 0 1 4.5 3h3A1.5 1.5 0 0 1 9 4.5v3A1.5 1.5 0 0 1 7.5 9h-3A1.5 1.5 0 0 1 3 7.5v-3Zm8 0A1.5 1.5 0 0 1 12.5 3h3A1.5 1.5 0 0 1 17 4.5v3A1.5 1.5 0 0 1 15.5 9h-3A1.5 1.5 0 0 1 11 7.5v-3Zm-8 8A1.5 1.5 0 0 1 4.5 11h3A1.5 1.5 0 0 1 9 12.5v3A1.5 1.5 0 0 1 7.5 17h-3A1.5 1.5 0 0 1 3 15.5v-3Zm8 0A1.5 1.5 0 0 1 12.5 11h3a1.5 1.5 0 0 1 1.5 1.5v3a1.5 1.5 0 0 1-1.5 1.5h-3a1.5 1.5 0 0 1-1.5-1.5v-3Z' } ],
		uncat: [ { d: 'M3 5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5Zm3 2a1 1 0 0 0 0 2h8a1 1 0 1 0 0-2H6Zm0 4a1 1 0 1 0 0 2h5a1 1 0 1 0 0-2H6Z', fillRule: 'evenodd', clipRule: 'evenodd' } ],
		plus: [ { d: 'M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z' } ],
		caret: [ { d: 'M7.21 14.77a.75.75 0 0 1 .02-1.06L11.168 10 7.23 6.29a.75.75 0 1 1 1.04-1.08l4.5 4.25a.75.75 0 0 1 0 1.08l-4.5 4.25a.75.75 0 0 1-1.06-.02Z', fillRule: 'evenodd', clipRule: 'evenodd' } ],
		search: [ { d: 'M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.452 4.391l3.328 3.329a.75.75 0 1 1-1.06 1.06l-3.329-3.328A7 7 0 0 1 2 9Z', fillRule: 'evenodd', clipRule: 'evenodd' } ],
		collapse: [ { d: 'M3 4.75A.75.75 0 0 1 3.75 4h12.5a.75.75 0 0 1 0 1.5H3.75A.75.75 0 0 1 3 4.75ZM3 10a.75.75 0 0 1 .75-.75h12.5a.75.75 0 0 1 0 1.5H3.75A.75.75 0 0 1 3 10Zm0 5.25a.75.75 0 0 1 .75-.75h12.5a.75.75 0 0 1 0 1.5H3.75a.75.75 0 0 1-.75-.75Z', fillRule: 'evenodd', clipRule: 'evenodd' } ],
		more: [ { d: 'M4 8.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3Zm6 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3Zm6 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3Z' } ],
		edit: [ { d: 'm5.433 13.917 1.262-3.155A4 4 0 0 1 7.58 9.42l6.92-6.918a2.121 2.121 0 0 1 3 3l-6.92 6.918c-.383.383-.84.685-1.343.886l-3.154 1.262a.5.5 0 0 1-.65-.65Z' } ],
		palette: [ { d: 'M10 2a8 8 0 1 0 0 16c.884 0 1.5-.694 1.5-1.5 0-.39-.145-.745-.384-1.015a1.5 1.5 0 0 1 1.123-2.485H14a4 4 0 0 0 4-4 7 7 0 0 0-8-7Zm-3.5 7a1 1 0 1 1 0-2 1 1 0 0 1 0 2Zm2-3a1 1 0 1 1 0-2 1 1 0 0 1 0 2Zm4 0a1 1 0 1 1 0-2 1 1 0 0 1 0 2Zm2 3a1 1 0 1 1 0-2 1 1 0 0 1 0 2Z', fillRule: 'evenodd', clipRule: 'evenodd' } ],
		zip: [
			{ d: 'M10.75 2.75a.75.75 0 0 0-1.5 0v8.614L6.295 8.235a.75.75 0 1 0-1.09 1.03l4.25 4.5a.75.75 0 0 0 1.09 0l4.25-4.5a.75.75 0 0 0-1.09-1.03l-2.955 3.129V2.75Z' },
			{ d: 'M3.5 12.75a.75.75 0 0 0-1.5 0v2.5A2.75 2.75 0 0 0 4.75 18h10.5A2.75 2.75 0 0 0 18 15.25v-2.5a.75.75 0 0 0-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5Z' },
		],
		trash: [ { d: 'M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4Z', fillRule: 'evenodd', clipRule: 'evenodd' } ],
		sort: [ { d: 'M2.24 6.8a.75.75 0 0 0 1.06-.04l1.95-2.1v8.59a.75.75 0 0 0 1.5 0V4.66l1.95 2.1a.75.75 0 1 0 1.1-1.02l-3.25-3.5a.75.75 0 0 0-1.1 0L2.2 5.74a.75.75 0 0 0 .04 1.06Zm8 6.4a.75.75 0 0 0-.04 1.06l3.25 3.5a.75.75 0 0 0 1.1 0l3.25-3.5a.75.75 0 1 0-1.1-1.02l-1.95 2.1V6.75a.75.75 0 0 0-1.5 0v8.59l-1.95-2.1a.75.75 0 0 0-1.06-.04Z', fillRule: 'evenodd', clipRule: 'evenodd' } ],
		expandAll: [ { d: 'M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z', fillRule: 'evenodd', clipRule: 'evenodd' } ],
		collapseAll: [ { d: 'M14.78 11.78a.75.75 0 0 1-1.06 0L10 8.06l-3.72 3.72a.75.75 0 1 1-1.06-1.06l4.25-4.25a.75.75 0 0 1 1.06 0l4.25 4.25a.75.75 0 0 1 0 1.06Z', fillRule: 'evenodd', clipRule: 'evenodd' } ],
	};

	function createSvgIcon( name ) {
		const ns = 'http://www.w3.org/2000/svg';
		const svg = document.createElementNS( ns, 'svg' );
		svg.setAttribute( 'viewBox', '0 0 20 20' );
		svg.setAttribute( 'fill', 'currentColor' );
		svg.setAttribute( 'aria-hidden', 'true' );
		( SVG_PATHS[ name ] || [] ).forEach( ( spec ) => {
			const path = document.createElementNS( ns, 'path' );
			path.setAttribute( 'd', spec.d );
			if ( spec.fillRule ) {
				path.setAttribute( 'fill-rule', spec.fillRule );
			}
			if ( spec.clipRule ) {
				path.setAttribute( 'clip-rule', spec.clipRule );
			}
			svg.appendChild( path );
		} );
		return svg;
	}

	const state = {
		tree: null,
		loadingPromise: null,
		activeFolder: 'all',
		mediaSort: 'date_desc',
		includeChildren: false,
		folderSortDir: 'asc',
		sidebarWidth: 260,
		expanded: new Set(),
		collapsed: false,
		instances: new Set(),
		dragPayload: null,
		treeTimer: 0,
	};

	function applySidebarWidth( width ) {
		const clamped = Math.max( 200, Math.min( 420, Number( width ) || 260 ) );
		state.sidebarWidth = clamped;
		document.documentElement.style.setProperty( '--mkmf-sidebar-w', clamped + 'px' );
	}

	function resolveInitialStartupFolder() {
		const mode = config.startupMode || 'all';
		if ( mode === 'uncategorized' ) {
			return '-1';
		}
		if ( mode === 'specific' && Number( config.startupFolderId ) > 0 ) {
			return String( Number( config.startupFolderId ) );
		}
		if ( mode === 'last' ) {
			try {
				const last = window.localStorage.getItem( 'mkmf_last_folder' );
				if ( last && ( last === 'all' || last === '-1' || /^\d+$/.test( last ) ) ) {
					return last;
				}
			} catch ( e ) {
				// Ignore storage restrictions.
			}
		}
		return 'all';
	}

	try {
		state.collapsed = window.localStorage.getItem( 'mkmf_collapsed' ) === '1';
		state.includeChildren = window.localStorage.getItem( 'mkmf_include_children' ) === '1';
		const savedWidth = Number( window.localStorage.getItem( 'mkmf_sidebar_w' ) );
		if ( savedWidth >= 200 && savedWidth <= 420 ) {
			applySidebarWidth( savedWidth );
		}
		const savedExpanded = JSON.parse( window.localStorage.getItem( 'mkmf_expanded' ) || '[]' );
		if ( Array.isArray( savedExpanded ) ) {
			savedExpanded.forEach( ( id ) => state.expanded.add( Number( id ) ) );
		}
	} catch ( e ) {
		// Ignore storage restrictions.
	}

	state.activeFolder = resolveInitialStartupFolder();

	// Folder number in the filter of another plugin. "All files" can also be a word or empty there.
	const filterNumber = ( value ) => Number( value ) || 0;

	function persistState() {
		try {
			window.localStorage.setItem( 'mkmf_collapsed', state.collapsed ? '1' : '0' );
			window.localStorage.setItem( 'mkmf_include_children', state.includeChildren ? '1' : '0' );
			window.localStorage.setItem( 'mkmf_sidebar_w', String( state.sidebarWidth ) );
			window.localStorage.setItem( 'mkmf_last_folder', String( state.activeFolder ) );
			window.localStorage.setItem( 'mkmf_expanded', JSON.stringify( Array.from( state.expanded ) ) );
		} catch ( e ) {
			// Ignore storage restrictions.
		}
	}

	function sprintf( template, ...args ) {
		let idx = 0;
		return String( template || '' ).replace( /%(?:(\d+)\$)?[sd]/g, ( _match, pos ) => {
			const i = pos ? Number( pos ) - 1 : idx++;
			return String( args[ i ] ?? '' );
		} );
	}

	function showToast( message, isError ) {
		const existing = document.querySelector( '.mkmf-toast' );
		if ( existing ) {
			existing.remove();
		}
		const el = document.createElement( 'div' );
		el.className = 'mkmf-toast' + ( isError ? ' is-error' : '' );
		el.textContent = message;
		document.body.appendChild( el );
		window.requestAnimationFrame( () => el.classList.add( 'is-visible' ) );
		window.setTimeout( () => {
			el.classList.remove( 'is-visible' );
			window.setTimeout( () => el.remove(), 220 );
		}, 2800 );
	}

	// With plain permalinks the REST base is index.php?rest_route=..., so it already has a query string.
	function restQuery( args ) {
		return ( config.restUrl.includes( '?' ) ? '&' : '?' ) + new URLSearchParams( args ).toString();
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
			res
				.text()
				.then( ( raw ) => {
					let data = null;
					try {
						data = raw ? JSON.parse( raw ) : null;
					} catch ( e ) {
						data = null;
					}
					if ( ! res.ok ) {
						throw new Error( ( data && data.message ) || i18n.errorGeneric || 'Error' );
					}
					return data;
				} )
		);
	}

	function loadTree( force ) {
		if ( ! force && state.tree ) {
			return Promise.resolve( state.tree );
		}
		if ( ! force && state.loadingPromise ) {
			return state.loadingPromise;
		}
		const qs = force ? restQuery( { fresh: '1' } ) : '';
		state.loadingPromise = apiRequest( '/tree' + qs, 'GET' )
			.then( ( data ) => {
				state.tree = data;
				state.loadingPromise = null;
				broadcastTreeUpdate();
				return data;
			} )
			.catch( ( err ) => {
				state.loadingPromise = null;
				showToast( err.message || i18n.errorGeneric, true );
				throw err;
			} );
		return state.loadingPromise;
	}

	// For callers that do not use the result. loadTree() has already shown the message.
	function reloadTree() {
		loadTree( true ).catch( () => {} );
	}

	function updateTreeFromResponse( data ) {
		if ( data && data.tree ) {
			state.tree = data.tree;
			broadcastTreeUpdate();
		} else {
			reloadTree();
		}
	}

	function broadcastTreeUpdate() {
		state.instances.forEach( ( inst ) => inst.renderTree() );
	}

	function findFolderById( id ) {
		if ( ! state.tree || ! Array.isArray( state.tree.flat ) ) {
			return null;
		}
		const target = Number( id );
		return state.tree.flat.find( ( f ) => Number( f.id ) === target ) || null;
	}

	function hasFilesBelow( node ) {
		if ( node.count_total !== undefined ) {
			return Number( node.count_total ) > 0;
		}
		// Not node.children: while searching, it only holds the folders that match.
		const flat = ( state.tree && state.tree.flat ) || [];
		// "above" skips parents that are hidden from this user; the ZIP includes the folders below them.
		const parents = new Map( flat.map( ( f ) => [ Number( f.id ), Number( f.above ?? f.parent ) ] ) );
		return flat.some( ( f ) => {
			const seen = new Set();
			let at = Number( f.count ) > 0 ? Number( f.id ) : 0;
			while ( at && at !== Number( node.id ) && ! seen.has( at ) ) {
				seen.add( at );
				at = parents.get( at ) || 0;
			}
			return at === Number( node.id );
		} );
	}

	function openConfirmDelete( folder, onConfirm ) {
		const backdrop = document.createElement( 'div' );
		backdrop.className = 'mkmf-modal-backdrop';

		const card = document.createElement( 'div' );
		card.className = 'mkmf-modal-card';

		const title = document.createElement( 'h3' );
		title.textContent = i18n.delete || 'Delete';

		const msg = document.createElement( 'p' );
		msg.textContent = sprintf( i18n.deleteConfirm, folder.name );

		const actions = document.createElement( 'div' );
		actions.className = 'mkmf-modal-actions';

		const cancelBtn = document.createElement( 'button' );
		cancelBtn.type = 'button';
		cancelBtn.className = 'mkmf-btn';
		cancelBtn.textContent = i18n.cancel || 'Cancel';
		cancelBtn.addEventListener( 'click', () => backdrop.remove() );

		const confirmBtn = document.createElement( 'button' );
		confirmBtn.type = 'button';
		confirmBtn.className = 'mkmf-btn mkmf-btn-danger';
		confirmBtn.textContent = i18n.delete || 'Delete';
		confirmBtn.addEventListener( 'click', () => {
			backdrop.remove();
			onConfirm();
		} );

		actions.appendChild( cancelBtn );
		actions.appendChild( confirmBtn );
		card.appendChild( title );
		card.appendChild( msg );
		card.appendChild( actions );
		backdrop.appendChild( card );

		backdrop.addEventListener( 'click', ( e ) => {
			if ( e.target === backdrop ) {
				backdrop.remove();
			}
		} );

		document.body.appendChild( backdrop );
		confirmBtn.focus();
	}

	function openColorPopover( anchorEl, folder, onSelect ) {
		document.querySelectorAll( '.mkmf-color-popover' ).forEach( ( el ) => el.remove() );

		const pop = document.createElement( 'div' );
		pop.className = 'mkmf-color-popover';

		const palette = Array.isArray( config.palette ) ? config.palette : [];
		palette.forEach( ( hex ) => {
			if ( ! isValidHexColor( hex ) ) {
				return;
			}
			const sw = document.createElement( 'button' );
			sw.type = 'button';
			sw.className = 'mkmf-swatch';
			sw.style.backgroundColor = hex;
			sw.title = hex;
			sw.addEventListener( 'click', () => {
				pop.remove();
				onSelect( hex );
			} );
			pop.appendChild( sw );
		} );

		const clearBtn = document.createElement( 'button' );
		clearBtn.type = 'button';
		clearBtn.className = 'mkmf-swatch is-clear';
		clearBtn.title = i18n.clearColor || 'No Color';
		clearBtn.addEventListener( 'click', () => {
			pop.remove();
			onSelect( '' );
		} );
		pop.appendChild( clearBtn );

		document.body.appendChild( pop );

		const rect = anchorEl.getBoundingClientRect();
		pop.style.top = Math.min( window.innerHeight - 50, rect.bottom + 6 ) + 'px';
		pop.style.left = Math.min( window.innerWidth - 230, Math.max( 8, rect.left - 80 ) ) + 'px';

		const closeHandler = ( e ) => {
			if ( ! pop.contains( e.target ) && e.target !== anchorEl ) {
				pop.remove();
				document.removeEventListener( 'mousedown', closeHandler );
			}
		};
		window.setTimeout( () => document.addEventListener( 'mousedown', closeHandler ), 0 );
	}

	function closeContextMenu() {
		document.querySelectorAll( '.mkmf-context-menu' ).forEach( ( el ) => el.remove() );
	}

	function openContextMenu( event, items ) {
		closeContextMenu();
		const menu = document.createElement( 'div' );
		menu.className = 'mkmf-context-menu';
		menu.setAttribute( 'role', 'menu' );

		items.forEach( ( item ) => {
			if ( item.divider ) {
				const div = document.createElement( 'div' );
				div.className = 'mkmf-ctx-divider';
				menu.appendChild( div );
				return;
			}
			const btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'mkmf-ctx-item' + ( item.danger ? ' is-danger' : '' );
			btn.setAttribute( 'role', 'menuitem' );
			if ( item.icon ) {
				btn.appendChild( createSvgIcon( item.icon ) );
			}
			const label = document.createElement( 'span' );
			label.textContent = item.label || '';
			btn.appendChild( label );
			btn.addEventListener( 'click', ( e ) => {
				e.stopPropagation();
				closeContextMenu();
				item.onClick( e );
			} );
			menu.appendChild( btn );
		} );

		document.body.appendChild( menu );

		const rect = menu.getBoundingClientRect();
		const anchor = event.detail === 0 && event.type === 'click' ? event.currentTarget.getBoundingClientRect() : null;
		const x = anchor ? anchor.left : event.clientX;
		const y = anchor ? anchor.bottom : event.clientY;
		const left = Math.min( window.innerWidth - rect.width - 8, Math.max( 8, x ) );
		const top = Math.min( window.innerHeight - rect.height - 8, Math.max( 8, y ) );
		menu.style.left = left + 'px';
		menu.style.top = top + 'px';

		// Opened from a button: arrow keys move through the items, and focus goes back afterwards.
		const opener = event.type === 'click' ? event.currentTarget : null;
		const buttons = Array.from( menu.querySelectorAll( '.mkmf-ctx-item' ) );
		menu.addEventListener( 'keydown', ( e ) => {
			const last = buttons.length - 1;
			const at = buttons.indexOf( document.activeElement );
			const next = {
				ArrowDown: at >= last ? 0 : at + 1,
				ArrowUp: at <= 0 ? last : at - 1,
				Home: 0,
				End: last,
			}[ e.key ];
			if ( next !== undefined ) {
				e.preventDefault();
				buttons[ next ].focus();
			} else if ( e.key === 'Tab' ) {
				closeContextMenu();
				if ( opener ) {
					opener.focus();
				}
			}
		} );
		buttons[ 0 ].focus( { preventScroll: true } );

		const dismiss = ( e ) => {
			if ( e.type === 'keydown' && e.key !== 'Escape' ) {
				return;
			}
			if ( e.type === 'mousedown' && menu.contains( e.target ) ) {
				return;
			}
			document.removeEventListener( 'mousedown', dismiss );
			document.removeEventListener( 'keydown', dismiss );
			// Already closed by choosing an item or by opening another menu.
			if ( ! menu.isConnected ) {
				return;
			}
			closeContextMenu();
			if ( e.type === 'keydown' && opener ) {
				opener.focus();
			}
		};
		document.addEventListener( 'mousedown', dismiss );
		document.addEventListener( 'keydown', dismiss );
	}

	/* ======================================================================
	   Sidebar Component
	   ====================================================================== */

	class SidebarInstance {
		constructor( options ) {
			this.container = options.container;
			this.onSelect = options.onSelect;
			this.onRefreshMedia = options.onRefreshMedia || function () {};
			this.placeFilesBelow = options.placeFilesBelow || ( () => {} );
			this.onQueryChange = options.onQueryChange || null;
			this.activeFolder = options.initialFolder || state.activeFolder || 'all';
			// Another folder plugin decides what is shown, so no row here is marked as open.
			this.otherShown = Boolean( options.otherShown );
			this.searchTerm = '';
			this.inlineParentId = null;
			this.renamingId = null;

			this.el = document.createElement( 'aside' );
			this.el.className = 'mkmf-sidebar';
			this.el.setAttribute( 'aria-label', i18n.folders || 'Folders' );

			this.el.addEventListener( 'dragover', ( e ) => {
				if ( isOwnDrag( e ) ) {
					scrollWhileDragging( this.body, e.clientY );
				}
			} );

			// Runs after the folder rows have handled the event.
			[ 'dragover', 'dragleave' ].forEach( ( type ) => {
				this.el.addEventListener( type, ( e ) => {
					if ( isOwnDrag( e ) ) {
						e.stopPropagation();
					}
				} );
			} );

			this.buildShell();
			this.syncCollapsedUI();
			state.instances.add( this );

			loadTree( false ).then( () => {
				// Validate startup folder still exists; otherwise safely fallback to 'all'.
				const num = Number( this.activeFolder );
				if ( num > 0 && ! findFolderById( num ) ) {
					this.activeFolder = 'all';
					state.activeFolder = 'all';
					persistState();
				}
				this.renderTree();
				if ( ! config.isListMode && this.activeFolder !== 'all' ) {
					if ( typeof this.onSelect === 'function' ) {
						this.onSelect( this.activeFolder );
					}
				}
			} ).catch( () => {} );
		}

		destroy() {
			state.instances.delete( this );
			if ( this.el && this.el.parentNode ) {
				this.el.parentNode.removeChild( this.el );
			}
		}

		buildShell() {
			this.el.replaceChildren();
			const inner = document.createElement( 'div' );
			inner.className = 'mkmf-sidebar-inner';
			this.el.appendChild( inner );

			// Header
			const head = document.createElement( 'div' );
			head.className = 'mkmf-sidebar-head';

			const title = document.createElement( 'div' );
			title.className = 'mkmf-sidebar-title';
			title.appendChild( createSvgIcon( 'folder' ) );
			const titleText = document.createElement( 'span' );
			titleText.textContent = i18n.folders || 'Folders';
			title.appendChild( titleText );

			const actions = document.createElement( 'div' );
			actions.className = 'mkmf-sidebar-head-actions';

			const newBtn = document.createElement( 'button' );
			newBtn.type = 'button';
			newBtn.className = 'mkmf-icon-btn is-primary mkmf-btn-new-root';
			newBtn.title = i18n.newFolder || 'New Folder';
			newBtn.appendChild( createSvgIcon( 'plus' ) );
			newBtn.addEventListener( 'click', () => {
				this.inlineParentId = 0;
				this.renamingId = null;
				this.renderTree();
			} );

			const toggleBtn = document.createElement( 'button' );
			toggleBtn.type = 'button';
			toggleBtn.className = 'mkmf-icon-btn mkmf-btn-collapse';
			toggleBtn.title = i18n.collapseSidebar || 'Collapse sidebar';
			toggleBtn.appendChild( createSvgIcon( 'collapse' ) );
			toggleBtn.addEventListener( 'click', () => {
				state.collapsed = ! state.collapsed;
				persistState();
				state.instances.forEach( ( inst ) => inst.syncCollapsedUI() );
			} );

			actions.appendChild( newBtn );
			actions.appendChild( toggleBtn );
			head.appendChild( title );
			head.appendChild( actions );
			inner.appendChild( head );

			// Body
			const body = document.createElement( 'div' );
			body.className = 'mkmf-sidebar-body';

			// Search
			const searchWrap = document.createElement( 'div' );
			searchWrap.className = 'mkmf-search-wrap';
			const searchIcon = document.createElement( 'span' );
			searchIcon.className = 'mkmf-search-icon';
			searchIcon.appendChild( createSvgIcon( 'search' ) );
			searchWrap.appendChild( searchIcon );
			const searchInput = document.createElement( 'input' );
			searchInput.type = 'search';
			searchInput.className = 'mkmf-search-input';
			searchInput.placeholder = i18n.searchPlaceholder || 'Search folders…';
			searchInput.addEventListener( 'input', ( e ) => {
				this.searchTerm = ( e.target.value || '' ).trim().toLowerCase();
				this.renderTree();
			} );
			searchWrap.appendChild( searchInput );
			body.appendChild( searchWrap );

			// Controls bar: media sort + include subfolders + tree actions
			const controlsBar = document.createElement( 'div' );
			controlsBar.className = 'mkmf-controls-bar';

			if ( ! config.isListMode ) {
				const sortSelect = document.createElement( 'select' );
				sortSelect.className = 'mkmf-sort-select';
				sortSelect.setAttribute( 'aria-label', i18n.sortMediaLabel || 'Sort media' );
				const sortOptions = [
					[ 'date_desc', i18n.sortDateDesc || 'Date: Newest' ],
					[ 'date_asc', i18n.sortDateAsc || 'Date: Oldest' ],
					[ 'title_asc', i18n.sortTitleAsc || 'Title: A → Z' ],
					[ 'title_desc', i18n.sortTitleDesc || 'Title: Z → A' ],
					[ 'filename_asc', i18n.sortFilenameAsc || 'Filename: A → Z' ],
					[ 'filename_desc', i18n.sortFilenameDesc || 'Filename: Z → A' ],
					[ 'size_desc', i18n.sortSizeDesc || 'Size: Largest' ],
					[ 'size_asc', i18n.sortSizeAsc || 'Size: Smallest' ],
				];
				sortOptions.forEach( ( pair ) => {
					const opt = document.createElement( 'option' );
					opt.value = pair[ 0 ];
					opt.textContent = pair[ 1 ];
					if ( pair[ 0 ] === state.mediaSort ) {
						opt.selected = true;
					}
					sortSelect.appendChild( opt );
				} );
				const sortNote = document.createElement( 'p' );
				sortNote.className = 'mkmf-sort-note';
				sortNote.textContent = i18n.sortLimitNote || '';
				const syncSortNote = () => {
					sortNote.hidden = ! /^(filename|size)_/.test( sortSelect.value );
				};
				syncSortNote();
				sortSelect.addEventListener( 'change', () => {
					syncSortNote();
					state.mediaSort = sortSelect.value;
					if ( typeof this.onQueryChange === 'function' ) {
						this.onQueryChange();
					}
				} );
				this.sortSelect = sortSelect;
				controlsBar.appendChild( sortSelect );
				controlsBar.appendChild( sortNote );
			}

			const controlsRow = document.createElement( 'div' );
			controlsRow.className = 'mkmf-controls-row';

			const subToggle = document.createElement( 'label' );
			subToggle.className = 'mkmf-sub-toggle';
			const subCheckbox = document.createElement( 'input' );
			subCheckbox.type = 'checkbox';
			subCheckbox.checked = state.includeChildren;
			subCheckbox.addEventListener( 'change', () => {
				state.includeChildren = Boolean( subCheckbox.checked );
				persistState();
				state.instances.forEach( ( inst ) => {
					if ( inst.subCheckbox && inst.subCheckbox !== subCheckbox ) {
						inst.subCheckbox.checked = state.includeChildren;
					}
					inst.renderFilesBelow();
				} );
				if ( typeof this.onQueryChange === 'function' ) {
					this.onQueryChange();
				} else if ( typeof this.onSelect === 'function' ) {
					this.onSelect( this.activeFolder );
				}
			} );
			this.subCheckbox = subCheckbox;
			const subText = document.createElement( 'span' );
			subText.textContent = i18n.includeSubfolders || 'Include subfolders';
			subToggle.appendChild( subCheckbox );
			subToggle.appendChild( subText );

			const treeTools = document.createElement( 'div' );
			treeTools.className = 'mkmf-tree-tools';

			const sortTreeBtn = document.createElement( 'button' );
			sortTreeBtn.type = 'button';
			sortTreeBtn.className = 'mkmf-tool-btn mkmf-btn-sort-tree';
			sortTreeBtn.title = i18n.sortFoldersAz || 'Sort folders A–Z';
			sortTreeBtn.appendChild( createSvgIcon( 'sort' ) );
			const sortTreeLabel = document.createElement( 'span' );
			sortTreeLabel.textContent = 'A–Z';
			sortTreeBtn.appendChild( sortTreeLabel );
			sortTreeBtn.addEventListener( 'click', () => {
				const dir = state.folderSortDir === 'asc' ? 'asc' : 'desc';
				apiRequest( '/folders/sort', 'POST', { direction: dir } )
					.then( ( data ) => {
						state.folderSortDir = dir === 'asc' ? 'desc' : 'asc';
						sortTreeLabel.textContent = state.folderSortDir === 'asc' ? 'A–Z' : 'Z–A';
						sortTreeBtn.title =
							state.folderSortDir === 'asc'
								? i18n.sortFoldersAz || 'Sort folders A–Z'
								: i18n.sortFoldersZa || 'Sort folders Z–A';
						updateTreeFromResponse( data );
						showToast( i18n.foldersSorted || 'Folders sorted.' );
					} )
					.catch( ( err ) => showToast( err.message, true ) );
			} );

			const expandAllBtn = document.createElement( 'button' );
			expandAllBtn.type = 'button';
			expandAllBtn.className = 'mkmf-tool-btn mkmf-btn-expand-all';
			expandAllBtn.title = i18n.expandAll || 'Expand all folders';
			expandAllBtn.appendChild( createSvgIcon( 'expandAll' ) );
			expandAllBtn.addEventListener( 'click', () => {
				if ( state.tree && Array.isArray( state.tree.flat ) ) {
					state.tree.flat.forEach( ( f ) => state.expanded.add( Number( f.id ) ) );
					persistState();
					broadcastTreeUpdate();
				}
			} );

			const collapseAllBtn = document.createElement( 'button' );
			collapseAllBtn.type = 'button';
			collapseAllBtn.className = 'mkmf-tool-btn mkmf-btn-collapse-all';
			collapseAllBtn.title = i18n.collapseAll || 'Collapse all folders';
			collapseAllBtn.appendChild( createSvgIcon( 'collapseAll' ) );
			collapseAllBtn.addEventListener( 'click', () => {
				state.expanded.clear();
				persistState();
				broadcastTreeUpdate();
			} );

			treeTools.appendChild( sortTreeBtn );
			treeTools.appendChild( expandAllBtn );
			treeTools.appendChild( collapseAllBtn );

			controlsRow.appendChild( subToggle );
			controlsRow.appendChild( treeTools );
			controlsBar.appendChild( controlsRow );
			body.appendChild( controlsBar );

			// System filters list
			this.systemList = document.createElement( 'ul' );
			this.systemList.className = 'mkmf-system-list';
			body.appendChild( this.systemList );

			const divider = document.createElement( 'div' );
			divider.className = 'mkmf-divider';
			body.appendChild( divider );

			// Tree container
			this.treeList = document.createElement( 'ul' );
			this.treeList.className = 'mkmf-tree-list';
			body.appendChild( this.treeList );

			inner.appendChild( body );
			this.body = body;

			// Footer
			const footer = document.createElement( 'div' );
			footer.className = 'mkmf-sidebar-footer';

			this.uploadIndicator = document.createElement( 'span' );
			this.uploadIndicator.className = 'mkmf-upload-indicator';
			footer.appendChild( this.uploadIndicator );

			if ( config.canManage ) {
				const toolsLink = document.createElement( 'a' );
				toolsLink.className = 'mkmf-footer-link';
				toolsLink.href = config.toolsUrl;
				toolsLink.textContent = i18n.toolsLink || 'Import / Tools';
				footer.appendChild( toolsLink );
			}

			inner.appendChild( footer );

			// Drag-to-resize handle on right edge
			const resizeHandle = document.createElement( 'div' );
			resizeHandle.className = 'mkmf-resize-handle';
			resizeHandle.addEventListener( 'mousedown', ( startEvent ) => {
				if ( state.collapsed ) {
					return;
				}
				startEvent.preventDefault();
				const startX = startEvent.clientX;
				const startW = state.sidebarWidth;
				document.body.classList.add( 'mkmf-resizing' );

				const onMove = ( moveEvent ) => {
					applySidebarWidth( startW + ( moveEvent.clientX - startX ) );
				};
				const onUp = () => {
					document.body.classList.remove( 'mkmf-resizing' );
					persistState();
					document.removeEventListener( 'mousemove', onMove );
					document.removeEventListener( 'mouseup', onUp );
				};
				document.addEventListener( 'mousemove', onMove );
				document.addEventListener( 'mouseup', onUp );
			} );
			this.el.appendChild( resizeHandle );
		}

		syncCollapsedUI() {
			this.el.classList.toggle( 'mkmf-collapsed', state.collapsed );
			if ( this.container ) {
				this.container.classList.toggle( 'mkmf-collapsed', state.collapsed );
			}
		}

		isOpen( id ) {
			return ! this.otherShown && this.activeFolder === String( id );
		}

		// A folder of another plugin was chosen after ours.
		giveWay( otherShown ) {
			this.activeFolder = 'all';
			state.activeFolder = 'all';
			this.otherShown = otherShown;
			persistState();
			this.renderTree();
		}

		selectFolder( folderId ) {
			this.otherShown = false;
			this.activeFolder = String( folderId );
			state.activeFolder = this.activeFolder;
			persistState();
			this.renderTree();
			if ( typeof this.onSelect === 'function' ) {
				this.onSelect( this.activeFolder );
			}
		}

		renderTree() {
			if ( ! state.tree ) {
				return;
			}

			const counts = state.tree.counts || { all: 0, uncategorized: 0 };

			// Render System Items (All + Uncategorized)
			this.systemList.replaceChildren();
			this.systemList.appendChild(
				this.buildSystemRow( 'all', i18n.allFiles || 'All Files', counts.all, 'all' )
			);
			this.systemList.appendChild(
				this.buildSystemRow( '-1', i18n.uncategorized || 'Uncategorized', counts.uncategorized, 'uncat' )
			);

			// Render Folder Tree
			this.treeList.replaceChildren();

			if ( this.inlineParentId === 0 ) {
				this.treeList.appendChild( this.buildInlineCreateRow( 0 ) );
			}

			const folders = state.tree.folders || [];
			const filtered = this.searchTerm ? this.filterNodes( folders, this.searchTerm ) : folders;

			if ( filtered.length === 0 && this.inlineParentId !== 0 ) {
				const empty = document.createElement( 'li' );
				empty.className = 'mkmf-empty-hint';
				empty.textContent = this.searchTerm ? ( i18n.noFoldersFound || 'No matching folders.' ) : '';
				if ( empty.textContent ) {
					this.treeList.appendChild( empty );
				}
			} else {
				filtered.forEach( ( node ) => {
					this.treeList.appendChild( this.buildFolderNode( node ) );
				} );
			}

			// Update footer upload destination indicator
			const numericActive = Number( this.activeFolder );
			if ( numericActive > 0 ) {
				const f = findFolderById( numericActive );
				this.uploadIndicator.textContent = f ? sprintf( i18n.uploadHint, f.name ) : '';
			} else {
				this.uploadIndicator.textContent = '';
			}
			this.renderFilesBelow();
		}

		// The number next to a folder can include subfolders while the folder itself is empty.
		renderFilesBelow() {
			const folder = this.otherShown ? null : findFolderById( this.activeFolder );
			const total = folder && ! state.includeChildren && ! Number( folder.count ) ? Number( folder.count_total ) || 0 : 0;
			const text = total ? sprintf( i18n.filesBelow, total ) : '';
			if ( ! this.filesBelow ) {
				if ( ! text ) {
					return;
				}
				this.filesBelow = document.createElement( 'p' );
				this.filesBelow.className = 'mkmf-files-below';
				this.filesBelow.setAttribute( 'role', 'status' );
				this.placeFilesBelow( this.filesBelow );
			}
			this.filesBelow.hidden = ! text;
			if ( this.filesBelow.textContent !== text ) {
				this.filesBelow.textContent = text;
			}
		}

		// WordPress may have drawn its part of the view again without the message.
		keepFilesBelow( root ) {
			if ( this.filesBelow && ! root.contains( this.filesBelow ) ) {
				this.placeFilesBelow( this.filesBelow );
			}
		}

		filterNodes( nodes, query ) {
			const matched = [];
			nodes.forEach( ( node ) => {
				const children = this.filterNodes( node.children || [], query );
				const selfMatch = String( node.name || '' ).toLowerCase().includes( query );
				if ( selfMatch || children.length > 0 ) {
					matched.push( Object.assign( {}, node, { children } ) );
				}
			} );
			return matched;
		}

		buildSystemRow( id, label, count, iconName ) {
			const li = document.createElement( 'li' );
			li.className = 'mkmf-node';

			const row = document.createElement( 'div' );
			row.className = 'mkmf-node-row' + ( this.isOpen( id ) ? ' is-active' : '' );
			row.dataset.folderId = String( id );

			const icon = document.createElement( 'span' );
			icon.className = 'mkmf-folder-icon';
			icon.appendChild( createSvgIcon( iconName ) );

			const text = document.createElement( 'span' );
			text.className = 'mkmf-node-label';
			text.textContent = label;

			const badge = document.createElement( 'span' );
			badge.className = 'mkmf-count-badge';
			badge.textContent = String( count );

			row.appendChild( icon );
			row.appendChild( text );
			row.appendChild( badge );

			row.addEventListener( 'click', () => this.selectFolder( id ) );

			// Allow dropping items on Uncategorized (-1) or folders on All (move to root).
			this.bindDropTarget( row, id === '-1' ? 0 : 'root' );

			li.appendChild( row );
			return li;
		}

		buildFolderNode( node ) {
			const li = document.createElement( 'li' );
			li.className = 'mkmf-node';
			li.dataset.id = String( node.id );

			const hasChildren = Array.isArray( node.children ) && node.children.length > 0;
			const isExpanded = this.searchTerm !== '' || state.expanded.has( Number( node.id ) );

			if ( this.renamingId === Number( node.id ) ) {
				li.appendChild( this.buildInlineRenameRow( node ) );
			} else {
				const row = document.createElement( 'div' );
				row.className = 'mkmf-node-row' + ( this.isOpen( node.id ) ? ' is-active' : '' );
				row.dataset.folderId = String( node.id );
				row.draggable = true;

				// Caret
				const caret = document.createElement( 'span' );
				caret.className = 'mkmf-caret' + ( hasChildren ? ( isExpanded ? ' is-open' : '' ) : ' is-empty' );
				caret.appendChild( createSvgIcon( 'caret' ) );
				if ( hasChildren ) {
					caret.addEventListener( 'click', ( e ) => {
						e.stopPropagation();
						const nid = Number( node.id );
						if ( state.expanded.has( nid ) ) {
							state.expanded.delete( nid );
						} else {
							state.expanded.add( nid );
						}
						persistState();
						this.renderTree();
					} );
				}

				// Folder icon
				const icon = document.createElement( 'span' );
				icon.className = 'mkmf-folder-icon';
				icon.appendChild( createSvgIcon( 'folder' ) );

				row.appendChild( caret );
				row.appendChild( icon );

				if ( isValidHexColor( node.color ) ) {
					const dot = document.createElement( 'span' );
					dot.className = 'mkmf-color-dot';
					dot.style.backgroundColor = node.color;
					row.appendChild( dot );
				}

				const label = document.createElement( 'span' );
				label.className = 'mkmf-node-label';
				label.textContent = node.name;
				label.title = node.name;
				row.appendChild( label );

				const badge = document.createElement( 'span' );
				badge.className = 'mkmf-count-badge';
				badge.textContent = String( node.count_total ?? ( node.count || 0 ) );
				row.appendChild( badge );
				if ( node.count_total !== undefined ) {
					// On the name, because the number gives way to the buttons under the pointer.
					const both = sprintf( i18n.countBoth, node.count || 0, node.count_total );
					label.title = node.name + '\n' + both;
					const spoken = document.createElement( 'span' );
					spoken.className = 'mkmf-sr-only';
					spoken.textContent = both;
					row.appendChild( spoken );
					badge.setAttribute( 'aria-hidden', 'true' );
				}

				// Quick hover actions
				const actions = document.createElement( 'span' );
				actions.className = 'mkmf-node-actions';

				actions.appendChild(
					this.buildMiniBtn( 'plus', i18n.newSubfolder, '', ( e ) => {
						e.stopPropagation();
						state.expanded.add( Number( node.id ) );
						this.inlineParentId = Number( node.id );
						this.renamingId = null;
						this.renderTree();
					} )
				);

				actions.appendChild(
					this.buildMiniBtn( 'more', i18n.moreActions, '', ( e ) => {
						e.stopPropagation();
						openNodeMenu( e );
					} )
				);

				row.appendChild( actions );

				row.addEventListener( 'click', () => this.selectFolder( node.id ) );

				// Shared by right-click and the "More actions" button.
				const openNodeMenu = ( e ) => {
					const menuItems = [
						{
							icon: 'plus',
							label: i18n.newSubfolder || 'New Subfolder',
							onClick: () => {
								state.expanded.add( Number( node.id ) );
								this.inlineParentId = Number( node.id );
								this.renamingId = null;
								this.renderTree();
							},
						},
						{
							icon: 'edit',
							label: i18n.rename || 'Rename',
							onClick: () => {
								this.renamingId = Number( node.id );
								this.inlineParentId = null;
								this.renderTree();
							},
						},
						{
							icon: 'palette',
							label: i18n.color || 'Color Tag',
							onClick: () => {
								openColorPopover( row, node, ( hex ) => {
									apiRequest( '/folders/' + node.id, 'PATCH', { color: hex } )
										.then( updateTreeFromResponse )
										.catch( ( err ) => showToast( err.message, true ) );
								} );
							},
						},
					];
					if ( Number( node.count ) > 0 || ( state.includeChildren && hasFilesBelow( node ) ) ) {
						menuItems.push( {
							icon: 'zip',
							label: i18n.downloadZip || 'Download ZIP',
							onClick: () => {
								window.location.href =
									config.restUrl +
									'/folders/' +
									node.id +
									'/zip' +
									restQuery(
										state.includeChildren
											? { _wpnonce: config.nonce, include_children: 'true' }
											: { _wpnonce: config.nonce }
									);
							},
						} );
					}
					menuItems.push( { divider: true } );
					menuItems.push( {
						icon: 'trash',
						label: i18n.delete || 'Delete',
						danger: true,
						onClick: () => {
							openConfirmDelete( node, () => {
								apiRequest( '/folders/' + node.id, 'DELETE' )
									.then( ( data ) => {
										if ( this.activeFolder === String( node.id ) ) {
											this.selectFolder( 'all' );
										}
										updateTreeFromResponse( data );
										this.onRefreshMedia();
										showToast( i18n.folderDeleted );
									} )
									.catch( ( err ) => showToast( err.message, true ) );
							} );
						},
					} );
					openContextMenu( e, menuItems );
				};
				row.addEventListener( 'contextmenu', ( e ) => {
					e.preventDefault();
					e.stopPropagation();
					openNodeMenu( e );
				} );

				// Drag folder to reparent
				row.addEventListener( 'dragstart', ( e ) => {
					state.dragPayload = { type: 'folder', id: Number( node.id ) };
					e.dataTransfer.effectAllowed = 'move';
					e.dataTransfer.setData( 'text/plain', 'mkmf-folder:' + node.id );
				} );

				row.addEventListener( 'dragend', () => {
					state.dragPayload = null;
					document.querySelectorAll( '.mkmf-node-row.is-drop-target' ).forEach( ( el ) => {
						el.classList.remove( 'is-drop-target' );
					} );
				} );

				// Drop attachments or other folders onto this folder
				this.bindDropTarget( row, Number( node.id ) );

				li.appendChild( row );
			}

			// Children list
			if ( hasChildren || this.inlineParentId === Number( node.id ) ) {
				const ul = document.createElement( 'ul' );
				ul.className = 'mkmf-children' + ( isExpanded || this.inlineParentId === Number( node.id ) ? '' : ' is-collapsed' );

				if ( this.inlineParentId === Number( node.id ) ) {
					ul.appendChild( this.buildInlineCreateRow( Number( node.id ) ) );
				}

				( node.children || [] ).forEach( ( child ) => {
					ul.appendChild( this.buildFolderNode( child ) );
				} );

				li.appendChild( ul );
			}

			return li;
		}

		buildMiniBtn( iconName, title, extraClass, onClick ) {
			const btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'mkmf-mini-btn' + ( extraClass ? ' ' + extraClass : '' );
			btn.title = title || '';
			btn.setAttribute( 'aria-label', title || '' );
			if ( iconName === 'more' ) {
				btn.setAttribute( 'aria-haspopup', 'menu' );
			}
			btn.appendChild( createSvgIcon( iconName ) );
			btn.addEventListener( 'click', onClick );
			return btn;
		}

		buildInlineCreateRow( parentId ) {
			const li = document.createElement( 'li' );
			const form = document.createElement( 'form' );
			form.className = 'mkmf-inline-form';

			const input = document.createElement( 'input' );
			input.type = 'text';
			input.className = 'mkmf-inline-input';
			input.placeholder = i18n.enterFolderName || 'Folder name';

			const close = () => {
				this.inlineParentId = null;
				this.renderTree();
			};

			form.addEventListener( 'submit', ( e ) => {
				e.preventDefault();
				const name = input.value.trim();
				if ( ! name ) {
					close();
					return;
				}
				apiRequest( '/folders', 'POST', { name, parent: parentId } )
					.then( ( data ) => {
						this.inlineParentId = null;
						if ( parentId > 0 ) {
							state.expanded.add( parentId );
							persistState();
						}
						updateTreeFromResponse( data );
						showToast( i18n.folderCreated );
					} )
					.catch( ( err ) => showToast( err.message, true ) );
			} );

			input.addEventListener( 'keydown', ( e ) => {
				if ( e.key === 'Escape' ) {
					close();
				}
			} );

			input.addEventListener( 'blur', () => {
				if ( ! input.value.trim() ) {
					close();
				}
			} );

			form.appendChild( input );
			li.appendChild( form );
			window.setTimeout( () => input.focus(), 10 );
			return li;
		}

		buildInlineRenameRow( node ) {
			const form = document.createElement( 'form' );
			form.className = 'mkmf-inline-form';

			const input = document.createElement( 'input' );
			input.type = 'text';
			input.className = 'mkmf-inline-input';
			input.value = node.name;

			const close = () => {
				this.renamingId = null;
				this.renderTree();
			};

			form.addEventListener( 'submit', ( e ) => {
				e.preventDefault();
				const name = input.value.trim();
				if ( ! name || name === node.name ) {
					close();
					return;
				}
				apiRequest( '/folders/' + node.id, 'PATCH', { name } )
					.then( ( data ) => {
						this.renamingId = null;
						updateTreeFromResponse( data );
						showToast( i18n.folderRenamed );
					} )
					.catch( ( err ) => showToast( err.message, true ) );
			} );

			input.addEventListener( 'keydown', ( e ) => {
				if ( e.key === 'Escape' ) {
					close();
				}
			} );

			input.addEventListener( 'blur', close );

			form.appendChild( input );
			window.setTimeout( () => {
				input.focus();
				input.select();
			}, 10 );
			return form;
		}

		bindDropTarget( rowEl, targetId ) {
			rowEl.addEventListener( 'dragover', ( e ) => {
				if ( ! state.dragPayload ) {
					return;
				}
				if ( targetId === 'root' && state.dragPayload.type !== 'folder' ) {
					return;
				}
				if ( state.dragPayload.type === 'folder' && Number( state.dragPayload.id ) === Number( targetId ) ) {
					return;
				}
				e.preventDefault();
				e.dataTransfer.dropEffect = 'move';
				rowEl.classList.add( 'is-drop-target' );
			} );

			rowEl.addEventListener( 'dragleave', () => {
				rowEl.classList.remove( 'is-drop-target' );
			} );

			rowEl.addEventListener( 'drop', ( e ) => {
				e.preventDefault();
				rowEl.classList.remove( 'is-drop-target' );
				const payload = state.dragPayload;
				state.dragPayload = null;
				if ( ! payload ) {
					return;
				}
				e.stopPropagation();

				if ( payload.type === 'attachments' && targetId !== 'root' ) {
					const folderId = Number( targetId );
					const folderName =
						folderId === 0
							? i18n.uncategorized || 'Uncategorized'
							: ( findFolderById( folderId ) || {} ).name || '';
					apiRequest( '/assign', 'POST', {
						folder_id: folderId,
						attachment_ids: payload.ids,
					} )
						.then( ( data ) => {
							updateTreeFromResponse( data );
							this.onRefreshMedia();
							showToast( sprintf( i18n.movedSuccess, payload.ids.length, folderName ) );
						} )
						.catch( ( err ) => showToast( err.message, true ) );
				} else if ( payload.type === 'folder' ) {
					const newParent = targetId === 'root' ? 0 : Number( targetId );
					if ( newParent === Number( payload.id ) ) {
						return;
					}
					apiRequest( '/folders/' + payload.id, 'PATCH', { parent: newParent } )
						.then( ( data ) => {
							if ( newParent > 0 ) {
								state.expanded.add( newParent );
								persistState();
							}
							updateTreeFromResponse( data );
						} )
						.catch( ( err ) => showToast( err.message, true ) );
				}
			} );
		}
	}

	/* ======================================================================
	   Attachment Drag & Drop Support (Grid, Modal, List Mode)
	   ====================================================================== */

	/**
	 * True while a media item or a folder is being dragged. Files dragged in from the
	 * computer never carry the text/plain type that these drags set.
	 */
	function isOwnDrag( e ) {
		return Boolean( state.dragPayload && e.dataTransfer && Array.from( e.dataTransfer.types ).includes( 'text/plain' ) );
	}

	// The WordPress uploader covers the screen with "Drop files to upload" on every dragover it
	// receives, whatever is being dragged. Keep these drags away from it so the folders stay
	// reachable. On every dragleave it hides that cover again up to two seconds later, which would
	// also hide it for a file dragged in from the computer by then. The sidebar does the same for
	// its own rows, after they have handled the event.
	[ 'dragover', 'dragleave' ].forEach( ( type ) => {
		window.addEventListener(
			type,
			( e ) => {
				if ( isOwnDrag( e ) && ! ( e.target instanceof window.Element && e.target.closest( '.mkmf-sidebar' ) ) ) {
					e.stopPropagation();
				}
			},
			true
		);
	} );

	const EDGE_SIZE = 36;
	const edgeScroll = { el: null, step: 0, until: 0, frame: 0 };

	// Scrolls the folder list while something is held near its top or bottom edge. Browsers repeat
	// dragover while the pointer rests, so the scrolling stops shortly after the last one.
	function scrollWhileDragging( el, y ) {
		const rect = el.getBoundingClientRect();
		edgeScroll.el = el;
		// The list can reach past the window, so use the part of it that is on screen.
		const adminBar = document.getElementById( 'wpadminbar' );
		const top = Math.max( rect.top, adminBar ? adminBar.getBoundingClientRect().bottom : 0 );
		const bottom = Math.min( rect.bottom, window.innerHeight );
		edgeScroll.step = y > bottom - EDGE_SIZE ? 6 : y < top + EDGE_SIZE ? -6 : 0;
		edgeScroll.until = window.performance.now() + 500;
		if ( edgeScroll.step && ! edgeScroll.frame ) {
			edgeScroll.frame = window.requestAnimationFrame( runEdgeScroll );
		}
	}

	function runEdgeScroll( now ) {
		if ( ! edgeScroll.step || ! state.dragPayload || now > edgeScroll.until ) {
			edgeScroll.frame = 0;
			return;
		}
		const el = edgeScroll.el;
		const before = el.scrollTop;
		el.scrollTop += edgeScroll.step;
		if ( el.scrollTop === before ) {
			// The list is at its end. Move the page while part of the list is still off screen.
			const rect = el.getBoundingClientRect();
			if ( edgeScroll.step > 0 ? rect.bottom > window.innerHeight : rect.top < 0 ) {
				window.scrollBy( 0, edgeScroll.step );
			}
		}
		edgeScroll.frame = window.requestAnimationFrame( runEdgeScroll );
	}

	let dragBadgeEl = null;

	function getDragBadge() {
		if ( ! dragBadgeEl ) {
			dragBadgeEl = document.createElement( 'div' );
			dragBadgeEl.className = 'mkmf-drag-badge';
			document.body.appendChild( dragBadgeEl );
		}
		return dragBadgeEl;
	}

	function enableAttachmentDragging( rootEl ) {
		const markDraggable = ( scope ) => {
			scope.querySelectorAll( '.attachment:not([draggable="true"])' ).forEach( ( item ) => {
				item.setAttribute( 'draggable', 'true' );
			} );
		};

		markDraggable( rootEl );

		const observer = new window.MutationObserver( () => markDraggable( rootEl ) );
		observer.observe( rootEl, { childList: true, subtree: true } );

		rootEl.addEventListener( 'dragstart', ( e ) => {
			const attEl = e.target.closest( '.attachment[data-id]' );
			if ( ! attEl ) {
				return;
			}
			const clickedId = Number( attEl.dataset.id );
			if ( ! clickedId ) {
				return;
			}

			let ids = [ clickedId ];
			if ( attEl.classList.contains( 'selected' ) ) {
				const selected = Array.from( rootEl.querySelectorAll( '.attachment.selected[data-id]' ) )
					.map( ( el ) => Number( el.dataset.id ) )
					.filter( ( n ) => n > 0 );
				if ( selected.length > 0 ) {
					ids = selected;
				}
			}

			state.dragPayload = { type: 'attachments', ids };
			e.dataTransfer.effectAllowed = 'move';
			e.dataTransfer.setData( 'text/plain', 'mkmf-attachments:' + ids.join( ',' ) );

			const badge = getDragBadge();
			badge.textContent = sprintf( i18n.movingItems, ids.length );
			e.dataTransfer.setDragImage( badge, 20, 16 );
		} );

		rootEl.addEventListener( 'dragend', () => {
			state.dragPayload = null;
			document.querySelectorAll( '.mkmf-node-row.is-drop-target' ).forEach( ( el ) => {
				el.classList.remove( 'is-drop-target' );
			} );
		} );

		return observer;
	}

	/* ======================================================================
	   wp.media Integration (Grid Mode + Every wp.media Modal)
	   ====================================================================== */

	function hookWpMedia() {
		if ( typeof window.wp === 'undefined' || ! window.wp.media || ! window.wp.media.view ) {
			return;
		}

		// Upload-to-active-folder hook via wp.Uploader
		if ( window.wp.Uploader && window.wp.Uploader.prototype && ! window.wp.Uploader.prototype._mkmfPatched ) {
			const origUploaderInit = window.wp.Uploader.prototype.init;
			const uploads = window.wp.Uploader.queue;

			// WordPress may take a file out of the uploader and add the same file again.
			const folderOfFile = new WeakMap();

			// WordPress does not add new files to a list that is filtered by folder, so the list
			// is loaded again once nothing is uploading.
			let refreshTimer = 0;
			const refreshAfterUploads = () => {
				window.clearTimeout( refreshTimer );
				refreshTimer = window.setTimeout( () => {
					if ( uploads && uploads.some( ( attachment ) => attachment.get( 'uploading' ) ) ) {
						return;
					}
					reloadTree();
					if ( ! config.isListMode ) {
						state.instances.forEach( ( inst ) => inst.onRefreshMedia() );
					}
				}, 450 );
			};

			// Images can be processed in the browser and sent to the REST API without going
			// through the uploader, so its own events do not report them. WordPress empties this
			// list when every upload is done, whichever way the files were sent.
			if ( uploads ) {
				uploads.on( 'reset', refreshAfterUploads );
			}

			window.wp.Uploader.prototype._mkmfPatched = true;
			window.wp.Uploader.prototype.init = function () {
				origUploaderInit.apply( this, arguments );
				if ( this.uploader ) {
					let sendingFolder = 0;
					const setFolderParam = ( up, folder ) => {
						up.settings.multipart_params = up.settings.multipart_params || {};
						if ( folder > 0 ) {
							up.settings.multipart_params.mkmf_folder = folder;
						} else {
							delete up.settings.multipart_params.mkmf_folder;
						}
					};

					// Each file keeps the folder that was open when it was added, even if another
					// folder is opened before its turn to upload. The priority puts this ahead of
					// the WordPress handlers: one starts the upload right away, the other copies
					// the parameters for the images it sends to the REST API.
					this.uploader.bind(
						'FilesAdded',
						( up, files ) => {
							files.forEach( ( file ) => {
								const source = file.getNative ? file.getNative() : null;
								file.mkmfFolder = source && folderOfFile.has( source )
									? folderOfFile.get( source )
									: Number( state.activeFolder );
								if ( source ) {
									folderOfFile.set( source, file.mkmfFolder );
								}
							} );
							if ( ! files.length ) {
								return;
							}
							setFolderParam( up, files[ 0 ].mkmfFolder );
							// A file that is being sent right now still reads these parameters, so
							// it gets its own folder back as soon as the new files are handed over.
							if ( up.state === window.plupload.STARTED ) {
								Promise.resolve().then( () => setFolderParam( up, sendingFolder ) );
							}
						},
						null,
						200
					);
					this.uploader.bind( 'BeforeUpload', ( up, file ) => {
						sendingFolder = file.mkmfFolder;
						setFolderParam( up, sendingFolder );
					} );
					// Fires once, after the last file the uploader sent itself.
					this.uploader.bind( 'UploadComplete', refreshAfterUploads );
				}
			};
		}

		// Extend wp.media.view.AttachmentsBrowser to inject sidebar into Grid & Modals
		const AttachmentsBrowser = window.wp.media.view.AttachmentsBrowser;
		if ( ! AttachmentsBrowser || AttachmentsBrowser.prototype._mkmfPatched ) {
			return;
		}

		const origRender = AttachmentsBrowser.prototype.render;
		const origDispose = AttachmentsBrowser.prototype.dispose;

		AttachmentsBrowser.prototype._mkmfPatched = true;

		AttachmentsBrowser.prototype.render = function () {
			const ret = origRender.apply( this, arguments );

			// "Edit gallery" and "Edit selection" use this view to show the chosen items, not the
			// media library. Choosing a folder there would replace those items.
			if ( this.collection instanceof window.wp.media.model.Selection ) {
				return ret;
			}

			if ( ! this._mkmfSidebar ) {
				// The server applies the chosen order. 'post__in' is the one value that keeps
				// WordPress from sorting the results by date again in the browser. A list without
				// a comparator can be reordered by hand, which would take over dragging to a
				// folder, so the list gets one that leaves the order as it is.
				const keepOrder = () => 0;

				// "Date: Newest" is the WordPress default, so nothing is sent for it, and after
				// another order was used the WordPress values are put back.
				const orderProps = () => {
					const list = this.collection;
					if ( state.mediaSort !== 'date_desc' ) {
						list.comparator = keepOrder;
						return { mkmf_sort: state.mediaSort, orderby: 'post__in' };
					}
					if ( list.comparator !== keepOrder ) {
						return { mkmf_sort: '' };
					}
					list.comparator = window.wp.media.model.Attachments.comparator;
					return list.props.get( 'uploadedTo' )
						? { mkmf_sort: '', orderby: 'menuOrder', order: 'ASC' }
						: { mkmf_sort: '', orderby: 'date', order: 'DESC' };
				};

				// The media type filter changes the order, so the chosen one is put back.
				this.listenTo( this.collection.props, 'change:orderby', ( props ) => {
					if ( this.collection.comparator === keepOrder ) {
						props.set( 'orderby', 'post__in' );
					}
				} );

				// Other folder plugins filter the same list. The folder that was chosen last counts:
				// ours takes their filter out of the query, theirs closes ours.
				const others = config.otherFilters || [];
				const showsOther = () => others.some( ( { param, all } ) =>
					this.collection.props.has( param ) && filterNumber( this.collection.props.get( param ) ) !== all
				);
				others.forEach( ( { param } ) => {
					this.listenTo( this.collection.props, 'change:' + param, ( props, value ) => {
						if ( value === undefined || ! this._mkmfSidebar ) {
							return;
						}
						this._mkmfSidebar.giveWay( showsOther() );
						if ( props.has( 'mkmf_folder' ) ) {
							props.set( 'mkmf_folder', 'all' );
						}
					} );
				} );

				// The folder open in the other plugin stays marked there, and a click on a marked folder
				// is ignored by its tree. That click brings back the filter taken out for ours, unless more
				// than one plugin could be meant.
				const takenOut = {};
				if ( others.length ) {
					this._mkmfReopenOther = ( e ) => {
						const row = e.target.closest( '[class*="-tree-treenode-selected"]' );
						if ( ! row || ! e.target.closest( '[class*="-tree-node-content-wrapper"]' ) || ! this.collection ) {
							return;
						}
						window.setTimeout( () => {
							const left = others.filter( ( { param } ) => param in takenOut && ! this.collection.props.has( param ) );
							if ( left.length === 1 ) {
								this.collection.props.set( left[ 0 ].param, takenOut[ left[ 0 ].param ] );
							}
						} );
					};
					document.addEventListener( 'click', this._mkmfReopenOther, true );
				}

				const applyCollectionQuery = ( folderId ) => {
					if ( this.collection && this.collection.props ) {
						const dropped = this._mkmfSidebar.otherShown
							? []
							: others.filter( ( { param, all, keep } ) => this.collection.props.has( param ) &&
								! ( keep && this.collection.props.get( param ) === all ) );
						dropped.forEach( ( { param, all, keep } ) => {
							takenOut[ param ] = this.collection.props.get( param );
							if ( keep ) {
								this.collection.props.set( param, all, { silent: true } );
							} else {
								this.collection.props.unset( param, { silent: true } );
							}
						} );
						const query = {
							mkmf_folder: folderId,
							mkmf_include_children: state.includeChildren ? '1' : '0',
							...orderProps(),
							...( dropped.length ? { mkmf_ts: Date.now() } : {} ),
						};
						// WordPress only loads again when a value changes, so clearing the list
						// for an unchanged query would leave it empty.
						if ( Object.keys( query ).every( ( key ) => this.collection.props.get( key ) === query[ key ] ) ) {
							return;
						}
						this.collection.props.set( query );
						if ( typeof this.collection.more === 'function' ) {
							this.collection.reset();
							this.collection.more();
						}
					}
				};

				this._mkmfSidebar = new SidebarInstance( {
					container: this.el,
					initialFolder: state.activeFolder || 'all',
					otherShown: ( state.activeFolder || 'all' ) === 'all' && showsOther(),
					onSelect: ( folderId ) => {
						applyCollectionQuery( folderId );
					},
					placeFilesBelow: ( el ) => {
						// Another plugin may have replaced the toolbar: then the window goes without the message.
						const toolbar = this.el.querySelector( ':scope > .media-toolbar' );
						if ( toolbar ) {
							toolbar.after( el );
						}
					},
					onQueryChange: () => {
						applyCollectionQuery( this._mkmfSidebar.activeFolder );
					},
					onRefreshMedia: () => {
						if ( this.collection && this.collection.props ) {
							this.collection.props.set( { mkmf_ts: Date.now() } );
						}
					},
				} );
				this._mkmfDragObserver = enableAttachmentDragging( this.el );
			}

			this.el.classList.add( 'mkmf-has-sidebar' );
			if ( ! this.el.contains( this._mkmfSidebar.el ) ) {
				this.el.insertBefore( this._mkmfSidebar.el, this.el.firstChild );
			}
			this._mkmfSidebar.keepFilesBelow( this.el );
			this._mkmfSidebar.syncCollapsedUI();

			return ret;
		};

		AttachmentsBrowser.prototype.dispose = function () {
			if ( this._mkmfDragObserver ) {
				this._mkmfDragObserver.disconnect();
				this._mkmfDragObserver = null;
			}
			if ( this._mkmfReopenOther ) {
				document.removeEventListener( 'click', this._mkmfReopenOther, true );
				this._mkmfReopenOther = null;
			}
			if ( this._mkmfSidebar ) {
				this._mkmfSidebar.destroy();
				this._mkmfSidebar = null;
			}
			return origDispose.apply( this, arguments );
		};
	}

	/* ======================================================================
	   upload.php?mode=list Sidebar Integration
	   ====================================================================== */

	function initListModeSidebar() {
		if ( ! config.isListMode ) {
			return;
		}

		// "Add Media File" opens another page here, so the address tells it which folder is open.
		if ( Number( config.currentList ) > 0 ) {
			document.querySelectorAll( 'a.page-title-action[href*="media-new.php"]' ).forEach( ( link ) => {
				const url = new window.URL( link.href );
				url.searchParams.set( 'mkmf_folder', String( Number( config.currentList ) ) );
				link.href = url.toString();
			} );
		}

		const form = document.getElementById( 'posts-filter' );
		if ( ! form || form.closest( '.mkmf-list-layout' ) ) {
			return;
		}

		// The filter form holds the folder menus of all plugins. Only the one that counts is sent: the
		// menu changed last, or the one the list shows now. Other plugins change their menu and send the
		// form through jQuery, which plain listeners do not notice.
		const others = config.otherFilters || [];
		if ( others.length && window.jQuery ) {
			const $form = window.jQuery( form );
			const $ours = $form.find( 'select[name="mkmf_folder"]' );
			const $theirs = $form.find( others.map( ( { param } ) => 'select[name="' + param + '"]' ).join( ',' ) );
			let otherCounts = Boolean( config.otherShown );
			$ours.on( 'change', () => {
				otherCounts = false;
			} );
			$theirs.on( 'change', () => {
				otherCounts = true;
			} );
			$form.on( 'submit', () => {
				const $unused = otherCounts ? $ours : $theirs;
				$unused.prop( 'disabled', true );
				// The browser may bring back this page as it was left.
				window.setTimeout( () => $unused.prop( 'disabled', false ) );
			} );
		}

		const layout = document.createElement( 'div' );
		layout.className = 'mkmf-list-layout';

		const main = document.createElement( 'div' );
		main.className = 'mkmf-list-main';

		form.parentNode.insertBefore( layout, form );
		main.appendChild( form );

		const sidebar = new SidebarInstance( {
			container: layout,
			initialFolder: config.currentList || 'all',
			otherShown: config.otherShown,
			onSelect: ( folderId ) => {
				const url = new window.URL( config.uploadUrl );
				url.searchParams.set( 'mode', 'list' );
				if ( folderId && ( folderId !== 'all' || others.length ) ) {
					url.searchParams.set( 'mkmf_folder', folderId );
				}
				if ( state.includeChildren ) {
					url.searchParams.set( 'mkmf_include_children', '1' );
				}
				window.location.href = url.toString();
			},
			placeFilesBelow: ( el ) => {
				main.prepend( el );
			},
			onRefreshMedia: () => {
				window.location.reload();
			},
		} );

		layout.appendChild( sidebar.el );
		layout.appendChild( main );

		// The filter form and the links in the Folder column open a folder too, so they carry the
		// choice made in the sidebar. The links for pages and sorting keep the address they are on.
		const include = document.createElement( 'input' );
		include.type = 'hidden';
		include.name = 'mkmf_include_children';
		include.value = '1';
		form.appendChild( include );
		const passOnChoice = () => {
			include.disabled = ! state.includeChildren;
			form.querySelectorAll( 'a.mkmf-col-badge' ).forEach( ( link ) => {
				const url = new window.URL( link.href );
				if ( state.includeChildren ) {
					url.searchParams.set( 'mkmf_include_children', '1' );
				} else {
					url.searchParams.delete( 'mkmf_include_children' );
				}
				link.href = url.toString();
			} );
		};
		passOnChoice();
		sidebar.subCheckbox.addEventListener( 'change', passOnChoice );

		// Allow dragging rows in List Mode into folders
		const tbody = document.getElementById( 'the-list' );
		if ( tbody ) {
			tbody.querySelectorAll( 'tr[id^="post-"]' ).forEach( ( tr ) => {
				tr.setAttribute( 'draggable', 'true' );
				tr.addEventListener( 'dragstart', ( e ) => {
					const attId = Number( tr.id.replace( 'post-', '' ) );
					if ( ! attId ) {
						return;
					}
					const checked = Array.from( tbody.querySelectorAll( 'input[name="media[]"]:checked' ) )
						.map( ( cb ) => Number( cb.value ) )
						.filter( ( n ) => n > 0 );
					const ids = checked.includes( attId ) ? checked : [ attId ];
					state.dragPayload = { type: 'attachments', ids };
					e.dataTransfer.effectAllowed = 'move';
					const badge = getDragBadge();
					badge.textContent = sprintf( i18n.movingItems, ids.length );
					e.dataTransfer.setDragImage( badge, 20, 16 );
				} );
			} );

			// Also fires when the drag is cancelled, so a later drag of something else does not move these files.
			tbody.addEventListener( 'dragend', () => {
				state.dragPayload = null;
			} );
		}
	}

	/* ======================================================================
	   Attachment Details Panel Sync
	   ====================================================================== */

	if ( typeof window.jQuery === 'function' ) {
		window.jQuery( document ).on( 'ajaxComplete', ( _event, _xhr, settings ) => {
			const data = settings && typeof settings.data === 'string' ? settings.data : '';
			if (
				data.includes( 'action=delete-post' ) ||
				( data.includes( 'action=save-attachment-compat' ) && data.includes( 'mkmf_folder_id' ) )
			) {
				window.clearTimeout( state.treeTimer );
				state.treeTimer = window.setTimeout( reloadTree, 200 );
			}
		} );
	}

	/* ======================================================================
	   Bootstrap
	   ====================================================================== */

	hookWpMedia();

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', () => {
			hookWpMedia();
			initListModeSidebar();
		} );
	} else {
		initListModeSidebar();
	}
} )( window, document );
