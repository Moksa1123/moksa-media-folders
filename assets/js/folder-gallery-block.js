/* global wp, mkmfBlockConfig */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element || ! wp.blockEditor || ! wp.components ) {
		return;
	}

	const { registerBlockType } = wp.blocks;
	const { createElement: el, useEffect, useState, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, RangeControl, ToggleControl, Placeholder } = wp.components;
	const ServerSideRender = wp.serverSideRender;
	const apiFetch = wp.apiFetch;
	const cfg = window.mkmfBlockConfig || {};
	const i18n = cfg.i18n || {};

	function flattenTreeOptions( nodes, depth ) {
		const out = [];
		const prefix = '— '.repeat( depth );
		( nodes || [] ).forEach( ( node ) => {
			out.push( {
				value: String( node.id ),
				label: prefix + node.name + ' (' + ( node.count || 0 ) + ')',
			} );
			if ( Array.isArray( node.children ) && node.children.length > 0 ) {
				out.push( ...flattenTreeOptions( node.children, depth + 1 ) );
			}
		} );
		return out;
	}

	registerBlockType( 'moksa/folder-gallery', {
		apiVersion: 3,
		title: i18n.title || 'Moksa Folder Gallery',
		description: i18n.description || '',
		category: 'media',
		icon: 'format-gallery',
		edit: function Edit( props ) {
			const { attributes, setAttributes } = props;
			const blockProps = useBlockProps();
			const [ folderOptions, setFolderOptions ] = useState( [
				{ value: '0', label: i18n.chooseOption || '— Choose a folder —' },
			] );

			useEffect( () => {
				if ( ! apiFetch ) {
					return;
				}
				apiFetch( { path: cfg.restPath || '/moksa-folders/v1/tree' } )
					.then( ( data ) => {
						const opts = [
							{ value: '0', label: i18n.chooseOption || '— Choose a folder —' },
							...flattenTreeOptions( ( data && data.folders ) || [], 0 ),
						];
						setFolderOptions( opts );
					} )
					.catch( () => {} );
			}, [] );

			const inspector = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: i18n.settingsTitle || 'Folder Gallery Settings', initialOpen: true },
					el( SelectControl, {
						label: i18n.selectFolder || 'Select Folder',
						value: String( attributes.folderId || 0 ),
						options: folderOptions,
						onChange: ( val ) => setAttributes( { folderId: parseInt( val, 10 ) || 0 } ),
					} ),
					el( RangeControl, {
						label: i18n.columns || 'Columns',
						value: attributes.columns || 3,
						min: 2,
						max: 6,
						onChange: ( val ) => setAttributes( { columns: val } ),
					} ),
					el( SelectControl, {
						label: i18n.imageSize || 'Image Size',
						value: attributes.imageSize || 'medium_large',
						options: [
							{ value: 'thumbnail', label: i18n.sizeThumbnail || 'Thumbnail' },
							{ value: 'medium', label: i18n.sizeMedium || 'Medium' },
							{ value: 'medium_large', label: i18n.sizeMediumLarge || 'Medium Large' },
							{ value: 'large', label: i18n.sizeLarge || 'Large' },
							{ value: 'full', label: i18n.sizeFull || 'Full Size' },
						],
						onChange: ( val ) => setAttributes( { imageSize: val } ),
					} ),
					el( SelectControl, {
						label: i18n.linkTo || 'Link Images To',
						value: attributes.linkTo || 'file',
						options: [
							{ value: 'none', label: i18n.linkNone || 'None' },
							{ value: 'file', label: i18n.linkFile || 'Full-size Image File' },
							{ value: 'attachment', label: i18n.linkAttachment || 'Attachment Page' },
						],
						onChange: ( val ) => setAttributes( { linkTo: val } ),
					} ),
					el( ToggleControl, {
						label: i18n.includeSubs || 'Include Subfolders',
						checked: Boolean( attributes.includeChildren ),
						onChange: ( val ) => setAttributes( { includeChildren: val } ),
					} ),
					el( RangeControl, {
						label: i18n.maxItems || 'Maximum Images',
						value: attributes.limit || 24,
						min: 1,
						max: 100,
						onChange: ( val ) => setAttributes( { limit: val } ),
					} )
				)
			);

			let preview;
			if ( ! attributes.folderId ) {
				preview = el( Placeholder, {
					icon: 'format-gallery',
					label: i18n.title || 'Moksa Folder Gallery',
					instructions: i18n.promptSelect || 'Select a media folder in the block sidebar.',
				} );
			} else if ( ServerSideRender ) {
				preview = el( ServerSideRender, {
					block: 'moksa/folder-gallery',
					attributes,
				} );
			} else {
				preview = el( 'p', null, 'Folder #' + attributes.folderId );
			}

			return el( Fragment, null, inspector, el( 'div', blockProps, preview ) );
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
