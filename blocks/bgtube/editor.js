(function (blocks, element, blockEditor, components, i18n) {
	'use strict';

	var el = element.createElement;
	var Fragment = element.Fragment;
	var InspectorControls = blockEditor.InspectorControls;
	var useBlockProps = blockEditor.useBlockProps;
	var PanelBody = components.PanelBody;
	var TextControl = components.TextControl;
	var Placeholder = components.Placeholder;
	var Notice = components.Notice;
	var __ = i18n.__;

	blocks.registerBlockType('bgtube/youtube', {
		edit: function (props) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps();
			var validId = /^[a-zA-Z0-9_-]{11}$/.test(attributes.videoId || '');

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __('Video settings', 'bgtube'), initialOpen: true },
						el(TextControl, {
							label: __('YouTube video ID', 'bgtube'),
							help: __('Enter the 11-character ID, not the full video URL.', 'bgtube'),
							value: attributes.videoId,
							onChange: function (value) { setAttributes({ videoId: value.trim() }); }
						}),
						el(TextControl, {
							label: __('Accessible video title', 'bgtube'),
							value: attributes.title,
							onChange: function (value) { setAttributes({ title: value }); }
						})
					)
				),
				el(
					'div',
					blockProps,
					el(
						Placeholder,
						{
							icon: 'video-alt3',
							label: __('BGTube YouTube', 'bgtube'),
							instructions: __('The video player will load on the published page after a visitor clicks Play.', 'bgtube')
						},
						el(TextControl, {
							label: __('YouTube video ID', 'bgtube'),
							placeholder: 'aqz-KE-bpKQ',
							value: attributes.videoId,
							onChange: function (value) { setAttributes({ videoId: value.trim() }); }
						}),
						el(TextControl, {
							label: __('Video title', 'bgtube'),
							value: attributes.title,
							onChange: function (value) { setAttributes({ title: value }); }
						}),
						attributes.videoId && !validId
							? el(Notice, { status: 'warning', isDismissible: false }, __('Enter a valid 11-character YouTube video ID.', 'bgtube'))
							: null,
						validId
							? el('p', null, __('Video ID saved. The frontend player is rendered dynamically.', 'bgtube'))
							: null
					)
				)
			);
		},
		save: function () {
			return null;
		}
	});
})(
	window.wp.blocks,
	window.wp.element,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.i18n
);
