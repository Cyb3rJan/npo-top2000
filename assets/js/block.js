(function (blocks, element, components, serverSideRender, blockEditor, i18n) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;

	blocks.registerBlockType('npo/top2000', {
		edit: function (props) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;

			return el(
				'div',
				blockEditor.useBlockProps(),
				el(
					blockEditor.InspectorControls,
					{},
					el(
						components.PanelBody,
						{ title: __('Weergave', 'npo-top2000'), initialOpen: true },
						el(components.TextControl, {
							label: __('Editie', 'npo-top2000'),
							help: __('Laat leeg voor de nieuwste geimporteerde lijst.', 'npo-top2000'),
							type: 'number',
							value: attributes.edition || '',
							onChange: function (waarde) {
								setAttributes({ edition: parseInt(waarde, 10) || 0 });
							}
						})
					)
				),
				el(serverSideRender, {
					block: 'npo/top2000',
					attributes: attributes
				})
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp.blocks, window.wp.element, window.wp.components, window.wp.serverSideRender, window.wp.blockEditor, window.wp.i18n);
