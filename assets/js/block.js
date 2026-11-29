(function (wp) {
	var el = wp.element.createElement;
	wp.blocks.registerBlockType('esign-forms/form', {
		title: 'eSign Form',
		icon: 'edit',
		category: 'widgets',
		attributes: { id: { type: 'number', default: 0 } },
		edit: function (props) {
			var forms = (window.ESFBlock && window.ESFBlock.forms) || [];
			var opts = [{ label: '— Select a form —', value: 0 }].concat(forms.map(function (f) {
				return { label: f.title || ('#' + f.id), value: f.id };
			}));
			return el('div', wp.blockEditor.useBlockProps(),
				el(wp.blockEditor.InspectorControls, null,
					el(wp.components.PanelBody, { title: 'Form' },
						el(wp.components.SelectControl, { label: 'Form', value: props.attributes.id, options: opts, onChange: function (v) { props.setAttributes({ id: parseInt(v, 10) }); } }))),
				props.attributes.id
					? el(wp.serverSideRender, { block: 'esign-forms/form', attributes: props.attributes })
					: el(wp.components.Placeholder, { icon: 'edit', label: 'eSign Form' },
						el(wp.components.SelectControl, { value: 0, options: opts, onChange: function (v) { props.setAttributes({ id: parseInt(v, 10) }); } }))
			);
		},
		save: function () { return null; }
	});
})(window.wp);
