( function ( blocks, element, blockEditor, components, i18n ) {
	'use strict';

	var el = element.createElement;
	var Fragment = element.Fragment;
	var InspectorControls = blockEditor.InspectorControls;
	var useBlockProps = blockEditor.useBlockProps;
	var PanelBody = components.PanelBody;
	var TextControl = components.TextControl;
	var SelectControl = components.SelectControl;
	var Placeholder = components.Placeholder;
	var Notice = components.Notice;
	var Button = components.Button;
	var MediaUpload = blockEditor.MediaUpload;
	var MediaUploadCheck = blockEditor.MediaUploadCheck;
	var __ = i18n.__;

	var ID_ONLY = /^[a-zA-Z0-9_-]{11}$/;
	var URL_ID = /(?:youtube(?:-nocookie)?\.com\/(?:watch\?(?:[^#]*&)?v=|embed\/|shorts\/|live\/|v\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})(?![a-zA-Z0-9_-])/;

	// Mirrors the PHP parser: a pasted URL becomes its 11-character ID.
	function extractId( input ) {
		var value = String( input || '' ).trim();
		if ( ID_ONLY.test( value ) ) {
			return value;
		}
		var match = value.match( URL_ID );
		return match ? match[ 1 ] : '';
	}

	var RATIO_CSS = { '': '16 / 9', '16:9': '16 / 9', '4:3': '4 / 3', '21:9': '21 / 9', '1:1': '1 / 1', '9:16': '9 / 16' };

	var RATIO_OPTIONS = [
		{ label: __( 'Default (from settings)', 'bgtube' ), value: '' },
		{ label: __( '16:9 (widescreen)', 'bgtube' ), value: '16:9' },
		{ label: __( '4:3', 'bgtube' ), value: '4:3' },
		{ label: __( '21:9 (ultrawide)', 'bgtube' ), value: '21:9' },
		{ label: __( '1:1 (square)', 'bgtube' ), value: '1:1' },
		{ label: __( '9:16 (vertical)', 'bgtube' ), value: '9:16' }
	];

	function preview( id, title, ratio, imageUrl ) {
		return el(
			'div',
			{ style: { position: 'relative', aspectRatio: RATIO_CSS[ ratio ] || '16 / 9', background: '#000', overflow: 'hidden', maxWidth: '100%' } },
			el( 'img', {
				src: imageUrl || 'https://i.ytimg.com/vi/' + id + '/hqdefault.jpg',
				alt: title || '',
				style: { display: 'block', width: '100%', height: '100%', objectFit: 'cover' }
			} ),
			el(
				'span',
				{ 'aria-hidden': 'true', style: { position: 'absolute', top: '50%', left: '50%', width: '72px', height: '50px', transform: 'translate(-50%, -50%)', borderRadius: '12px', background: '#f00' } },
				el( 'span', { style: { position: 'absolute', top: '50%', left: '53%', transform: 'translate(-50%, -50%)', width: 0, height: 0, borderTop: '10px solid transparent', borderBottom: '10px solid transparent', borderLeft: '17px solid #fff' } } )
			)
		);
	}

	blocks.registerBlockType( 'bgtube/youtube', {
		edit: function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps();
			var raw = attributes.videoId || '';
			var validId = ID_ONLY.test( raw );

			function onVideoChange( value ) {
				// A pasted URL turns into its ID. Partial typing is kept as typed.
				var id = extractId( value );
				setAttributes( { videoId: id || value.trim() } );
			}

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Video settings', 'bgtube' ), initialOpen: true },
						el( TextControl, {
							label: __( 'YouTube URL or video ID', 'bgtube' ),
							help: __( 'Paste the video link or the 11-character ID.', 'bgtube' ),
							value: raw,
							onChange: onVideoChange
						} ),
						el( TextControl, {
							label: __( 'Video title (for screen readers)', 'bgtube' ),
							value: attributes.title,
							onChange: function ( value ) { setAttributes( { title: value } ); }
						} ),
						el( TextControl, {
							label: __( 'Start at (optional)', 'bgtube' ),
							help: __( 'Examples: 90, 1:30 or 1m30s.', 'bgtube' ),
							value: attributes.start,
							onChange: function ( value ) { setAttributes( { start: value.trim() } ); }
						} ),
						el( SelectControl, {
							label: __( 'Aspect ratio', 'bgtube' ),
							value: attributes.ratio,
							options: RATIO_OPTIONS,
							onChange: function ( value ) { setAttributes( { ratio: value } ); }
						} )
					),
					el(
						PanelBody,
						{ title: __( 'Thumbnail', 'bgtube' ), initialOpen: false },
						el( 'p', null, __( 'By default the YouTube thumbnail is used. Choose your own image to replace it for this embed.', 'bgtube' ) ),
						el(
							MediaUploadCheck,
							null,
							el( MediaUpload, {
								allowedTypes: [ 'image' ],
								value: attributes.imageId,
								onSelect: function ( media ) {
									var url = media.sizes && media.sizes.large ? media.sizes.large.url : media.url;
									setAttributes( { imageId: media.id, imageUrl: url } );
								},
								render: function ( obj ) {
									return el(
										Button,
										{ variant: 'secondary', onClick: obj.open },
										attributes.imageId ? __( 'Replace custom image', 'bgtube' ) : __( 'Choose custom image', 'bgtube' )
									);
								}
							} )
						),
						attributes.imageId
							? el(
								Button,
								{ variant: 'link', isDestructive: true, style: { marginLeft: '12px' }, onClick: function () { setAttributes( { imageId: 0, imageUrl: '' } ); } },
								__( 'Use YouTube thumbnail', 'bgtube' )
							)
							: null
					)
				),
				el(
					'div',
					blockProps,
					validId
						? preview( raw, attributes.title, attributes.ratio, attributes.imageUrl )
						: el(
							Placeholder,
							{
								icon: 'video-alt3',
								label: __( 'BGTube YouTube', 'bgtube' ),
								instructions: __( 'Paste a YouTube link or video ID. The player loads on the published page after a visitor clicks play.', 'bgtube' )
							},
							el( TextControl, {
								label: __( 'YouTube URL or video ID', 'bgtube' ),
								placeholder: 'https://youtu.be/aqz-KE-bpKQ',
								value: raw,
								onChange: onVideoChange
							} ),
							raw
								? el( Notice, { status: 'warning', isDismissible: false }, __( 'This is not a valid YouTube link or 11-character video ID yet.', 'bgtube' ) )
								: null
						)
				)
			);
		},
		save: function () {
			return null;
		}
	} );
} )(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.i18n
);
