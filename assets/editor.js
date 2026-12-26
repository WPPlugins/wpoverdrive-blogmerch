(() => {
	'use strict';

	const { createElement: h, Fragment, useEffect, useRef, useState, useId } = wp.element;
	const { __, sprintf } = wp.i18n;
	const { Popover, Modal, Button } = wp.components;
	const { RichTextToolbarButton, useBlockProps, InspectorControls, useBlockEditContext } = wp.blockEditor;
	const { createBlock, registerBlockType } = wp.blocks;
	const rich = wp.richText;
	const editorStore = 'core/block-editor';
	const formatName = 'blogmerch/product-tag';
	const cardName = 'blogmerch/product-card';
	const mark = globalThis.blogmerchEditor.mark;
	const available = globalThis.blogmerchEditor.availableLayouts;
	const checkout = globalThis.blogmerchEditor.checkout;

	const layouts = Object.entries(globalThis.blogmerchEditor.layouts).map(([id, [title, copy]]) => ({ id, title, copy }));
	const isCard = (layout) => layout !== 'inline' && layout !== 'text';
	const brand = () => h('img', { className: 'bm-brand-mark', src: mark, alt: '', width: 22, height: 16 });
	const image = (item) => item.image ? h('img', { src: item.image, alt: '', loading: 'lazy', decoding: 'async' }) : null;

	function domain(url) {
		try {
			return new URL(url).hostname;
		} catch {
			return '';
		}
	}

	function idForPlacement() {
		return globalThis.crypto?.randomUUID?.() || 'bm-' + Date.now() + '-' + Math.random().toString(36).slice(2);
	}

	function Card({ item, layout, interactive = false, appearance = {} }) {
		if (!item?.url || !item.name) return null;
		const previewClick = interactive ? undefined : (event) => event.preventDefault();
		const linkProps = { href: item.url, onClick: previewClick, tabIndex: interactive ? undefined : -1 };
		const picture = item.image ? h('span', { className: 'blogmerch-card__image' }, image(item)) : null;
		const theme = ['neutral', 'dark', 'brand'].includes(appearance.theme) ? ' blogmerch-card--theme-' + appearance.theme : '';
		const classes = 'blogmerch-card blogmerch-card--' + layout + (picture ? '' : ' blogmerch-card--no-image') + theme;
		const customButton = typeof appearance.buttonText === 'string' ? appearance.buttonText : '';
		if (layout === 'compact') {
			return h('a', { className: classes, ...linkProps },
				picture,
				h('span', { className: 'blogmerch-card__body' },
					h('strong', { className: 'blogmerch-card__title' }, item.name),
					h('small', null, domain(item.url))),
				h('span', { className: 'blogmerch-card__arrow', 'aria-hidden': 'true' }, '↗'));
		}
		return h('div', { className: classes },
			picture,
			h('div', { className: 'blogmerch-card__body' },
				h('strong', { className: 'blogmerch-card__title' }, item.name),
				item.description && !appearance.hideDescription && h('p', { className: 'blogmerch-card__description' }, item.description),
				h('a', { className: 'blogmerch-card__button', ...linkProps,
					/* translators: %s: product name. */
				'aria-label': customButton ? customButton + ' — ' + item.name : interactive ? (item.linkLabel || 'View product: ' + item.name) : sprintf(__('View product: %s', 'wpoverdrive-blogmerch'), item.name) },
				customButton || (interactive ? (item.cta || 'View product') : __('View product', 'wpoverdrive-blogmerch')), h('span', { 'aria-hidden': 'true' }, ' ↗'))));
	}

	function snapshotOf(item) {
		return {
			name: item.name, url: item.url, description: item.description || '', image: item.image || '',
			cta: __('View product', 'wpoverdrive-blogmerch'),
			/* translators: %s: product name. */
			linkLabel: sprintf(__('View product: %s', 'wpoverdrive-blogmerch'), item.name),
		};
	}

	function useProducts(query, enabled) {
		const [state, setState] = useState({ query: null, items: [], error: false });
		useEffect(() => {
			if (!enabled) return;
			const abort = new AbortController();
			const timer = setTimeout(async () => {
				try {
					const result = await wp.apiFetch({ path: '/blogmerch/v1/products?q=' + encodeURIComponent(query), signal: abort.signal });
					if (!abort.signal.aborted) setState({ query, items: result.items, error: false });
				} catch {
					if (!abort.signal.aborted) setState({ query, items: [], error: true });
				}
			}, 170);
			return () => {
				clearTimeout(timer);
				abort.abort();
			};
		}, [query, enabled]);
		return state.query === query ? state : { items: [], loading: true, error: false };
	}

	function useProduct(id) {
		const [state, setState] = useState({ id: 0, item: null, missing: false });
		useEffect(() => {
			if (!id) return;
			const abort = new AbortController();
			wp.apiFetch({ path: '/blogmerch/v1/products/' + Number(id), signal: abort.signal })
				.then((item) => { if (!abort.signal.aborted) setState({ id, item, missing: false }); })
				.catch((error) => { if (!abort.signal.aborted) setState({ id, item: null, missing: error?.data?.status === 404 }); });
			return () => abort.abort();
		}, [id]);
		return state.id === id ? state : { item: null, missing: false };
	}

	function Options({ result, select, active = 0, listId, keyboard = false }) {
		return h('div', { className: 'bm-options', role: 'listbox', id: listId, 'aria-label': __('Products', 'wpoverdrive-blogmerch') },
			result.loading ? h('p', { role: 'status' }, __('Finding products…', 'wpoverdrive-blogmerch'))
				: result.error ? h('p', { role: 'status' }, __('Could not load products. Try searching again.', 'wpoverdrive-blogmerch'))
					: result.items.length === 0 ? h('p', { role: 'status' }, __('No matching products.', 'wpoverdrive-blogmerch'))
						: result.items.map((item, i) => h('button', {
							key: item.id, id: listId + '-' + i, type: 'button', role: 'option',
							'aria-selected': i === active,
							onMouseDown: keyboard ? (event) => event.preventDefault() : undefined,
							onClick: () => select(item), title: item.url,
						}, h('span', { className: 'bm-option-img' }, image(item) || brand()),
						h('span', { className: 'bm-option-copy' }, h('strong', null, item.name), h('small', null, domain(item.url))),
						keyboard && i === active ? h('small', { 'aria-hidden': 'true' }, '↵') : null)));
	}

	function Search({ select }) {
		const [query, setQuery] = useState('');
		const id = useId();
		const result = useProducts(query, true);
		return h('div', { className: 'bm-search-panel' },
			h('label', { htmlFor: id }, __('Search by product name or link', 'wpoverdrive-blogmerch')),
			h('input', { id, type: 'search', value: query, onChange: (event) => setQuery(event.target.value) }),
			h(Options, { result, listId: id + '-list', select }));
	}

	function LayoutChooser({ item, current, choose, close, allowCards = true, cardsOnly = false }) {
		const [selected, setSelected] = useState(current);
		const [lockedPreview, setLockedPreview] = useState('');
		const displayed = lockedPreview || selected;
		const choices = layouts.filter((layout) => (!cardsOnly || isCard(layout.id)) && (allowCards || !isCard(layout.id)));
		return h(Modal, { title: __('Choose a product layout', 'wpoverdrive-blogmerch'), className: 'bm-layout-dialog', onRequestClose: close, size: 'large' },
			h('div', { className: 'bm-dialog-product' }, brand(), h('strong', null, item.name)),
			h('div', { className: 'bm-layouts' },
				h('fieldset', { className: 'bm-layout-options' },
					h('legend', { className: 'screen-reader-text' }, __('Display layout', 'wpoverdrive-blogmerch')),
					choices.map((layout) => available.includes(layout.id) ? h('label', { key: layout.id, className: selected === layout.id ? 'is-selected' : '' },
						h('input', { type: 'radio', name: 'bm-layout', checked: selected === layout.id, onChange: () => setSelected(layout.id), onClick: () => setLockedPreview('') }),
						h('span', null, h('strong', null, layout.title), h('small', null, layout.copy)))
						: h('button', { type: 'button', key: layout.id, className: 'bm-pro-option', onClick: () => setLockedPreview(layout.id) },
							h('span', { className: 'dashicons dashicons-lock', 'aria-hidden': 'true' }),
							h('span', null, h('strong', null, layout.title), ' ', h('span', { className: 'bm-pro-badge' }, __('PRO', 'wpoverdrive-blogmerch')), h('small', null, layout.copy))))),
				h('div', { className: 'bm-layout-preview' },
					h('strong', null, __('Article preview', 'wpoverdrive-blogmerch')),
					isCard(displayed) ? h(Card, { item, layout: displayed }) :
						h('p', null, h('a', { className: displayed === 'inline' ? 'blogmerch-tag' : 'blogmerch-text-link', href: item.url,
							onClick: (event) => event.preventDefault(), tabIndex: -1
						}, displayed === 'inline' ? image(item) : null, item.name)),
					lockedPreview && h('p', { role: 'status' }, __('Preview only. This layout is part of the Pro add-on.', 'wpoverdrive-blogmerch'), checkout && h('a', { href: checkout }, ' ' + __('Explore the Pro add-on', 'wpoverdrive-blogmerch'))))),
			h('div', { className: 'bm-dialog-actions' },
				h('span', null, __('This layout applies to this placement.', 'wpoverdrive-blogmerch')),
				h('div', null, h(Button, { variant: 'secondary', onClick: close }, __('Cancel', 'wpoverdrive-blogmerch')),
					h(Button, { variant: 'primary', disabled: Boolean(lockedPreview) || !available.includes(selected), onClick: () => choose(selected) }, __('Apply layout', 'wpoverdrive-blogmerch')))));
	}

	function mentionAt(value) {
		if (value.start === undefined || value.start !== value.end) return null;
		const prefix = value.text.slice(0, value.start);
		const match = prefix.match(/(?:^|[\s([{])@([^@\n]{0,75})$/u);
		if (!match) return null;
		const start = value.start - match[1].length - 1;
		if (value.formats?.[start]?.some((format) => format.type === 'core/link' || format.type === formatName)) return null;
		return { query: match[1].trim().replace(/^\+\s*/, ''), start, end: value.start };
	}

	function tagFormat(item, layout, placement, hideEditorPick = Boolean(item.hideEditorPick)) {
		return { type: formatName, attributes: {
			url: item.url, product: String(item.id), productName: item.name, presentation: layout, placement: placement || idForPlacement(),
			...(hideEditorPick ? { hideEditorPick: '1' } : {}),
		} };
	}

	function tagRange(value, placement) {
		function contains(index) {
			return value.formats?.[index]?.some((format) => format.type === formatName && format.attributes?.placement === placement);
		}
		let start = value.start;
		if (!contains(start)) start--;
		let end = start + 1;
		while (start > 0 && contains(start - 1)) start--;
		while (end < value.text.length && contains(end)) end++;
		return { start: Math.max(0, start), end: Math.max(0, end) };
	}

	function TagEditor({ value, onChange, onFocus, contentRef, activeAttributes, isActive }) {
		const { clientId, name } = useBlockEditContext();
		const [dismissed, setDismissed] = useState(null);
		const [choice, setChoice] = useState({ query: '', index: 0 });
		const [mode, setMode] = useState('');
		const [closed, setClosed] = useState('');
		const listId = useId();
		const anchor = rich.useAnchor({ editableContentElement: contentRef.current, settings: formatSettings });
		const supported = name === 'core/paragraph';
		const mention = supported && !mode && !isActive ? mentionAt(value) : null;
		const mentionKey = mention ? mention.start + ':' + mention.end + ':' + mention.query : '';
		const show = Boolean(mention && dismissed !== mentionKey);
		const results = useProducts(mention?.query || '', show);
		const position = choice.query === mentionKey ? choice.index : 0;
		const id = Number(activeAttributes.product || 0);
		const { item, missing } = useProduct(id);
		const current = activeAttributes.presentation === 'text' ? 'text' : 'inline';
		const activeItem = item || (id ? { id, name: __('Saved product', 'wpoverdrive-blogmerch'), url: activeAttributes.url } : null);
		const ctx = useRef({});

		function placementLayout(product) {
			const layout = available.includes(product.defaultLayout) ? product.defaultLayout : 'inline';
			if (!isCard(layout)) return layout;
			const store = wp.data.select(editorStore);
			return store.canInsertBlockType(cardName, store.getBlockRootClientId(clientId)) ? layout : 'inline';
		}

		function insertCards(cards) {
			const store = wp.data.select(editorStore);
			const root = store.getBlockRootClientId(clientId);
			const blocks = cards.map(({ item, layout, placement, hideEditorPick = Boolean(item.hideEditorPick) }) => createBlock(cardName, {
				productId: item.id, snapshot: snapshotOf(item), layout, placementId: placement || idForPlacement(), hideEditorPick,
			}));
			wp.data.dispatch(editorStore).insertBlocks(blocks, store.getBlockIndex(clientId, root) + 1, root, false);
		}

		function insert(itemToInsert) {
			const range = mention && mode !== 'replace' ? mention
				: isActive ? tagRange(value, activeAttributes.placement) : { start: value.start, end: value.end };
			if (range.start === undefined) return;
			const label = itemToInsert.name;
			const layout = isActive ? current : placementLayout(itemToInsert);
			let updated = rich.removeFormat(value, 'core/link', range.start, range.end);
			updated = rich.removeFormat(updated, formatName, range.start, range.end);
			updated = rich.insert(updated, label, range.start, range.end);
			if (!isCard(layout)) {
				updated = rich.applyFormat(updated, tagFormat(itemToInsert, layout, activeAttributes.placement), range.start, range.start + label.length);
			}
			const after = range.start + label.length;
			if (mention || range.start === range.end) {
				updated = rich.insert(updated, ' ', after, after);
				updated = rich.removeFormat(updated, formatName, after, after + 1);
			}
			const caret = after + (mention || range.start === range.end ? 1 : 0);
			setDismissed(mentionKey);
			setMode('');
			setClosed(String(itemToInsert.id));
			onChange({ ...updated, start: caret, end: caret, activeFormats: [] });
			if (isCard(layout)) insertCards([{ item: itemToInsert, layout }]);
			onFocus?.();
		}

		function chooseLayout(layout) {
			if (!isActive || !activeItem) return;
			const range = tagRange(value, activeAttributes.placement);
			const plain = rich.removeFormat(value, formatName, range.start, range.end);
			const hideEditorPick = activeAttributes.hideEditorPick === '1';
			if (isCard(layout)) {
				const store = wp.data.select(editorStore);
				const root = store.getBlockRootClientId(clientId);
				if (!store.canInsertBlockType(cardName, root)) return;
				onChange({ ...plain, start: range.end, end: range.end, activeFormats: [] });
				insertCards([{ item: activeItem, layout, placement: activeAttributes.placement, hideEditorPick }]);
			} else {
				onChange(rich.applyFormat(plain, tagFormat(activeItem, layout, activeAttributes.placement, hideEditorPick), range.start, range.end));
			}
			setMode('');
		}

		function applyMatches(matches) {
			let updated = value;
			let { start, end } = value;
			let selected = null;
			const cards = [];
			for (const match of [...matches].reverse()) {
				const hasLinkOrCode = value.formats.slice(match.start, match.end).some((formats) =>
					formats?.some((format) => ['core/link', 'core/code', formatName].includes(format.type)));
				if (hasLinkOrCode) continue;
				const atEnd = match.end === value.text.length && start === match.end && end === match.end;
				const replacement = match.name + (atEnd ? ' ' : '');
				const layout = placementLayout(match);
				updated = rich.insert(updated, replacement, match.start, match.end);
				if (isCard(layout)) cards.unshift({ item: match, layout });
				else updated = rich.applyFormat(updated, tagFormat(match, layout), match.start, match.start + match.name.length);
				const move = (offset) => offset <= match.start ? offset
					: offset >= match.end ? offset + replacement.length - (match.end - match.start)
						: match.start + match.name.length;
				start = move(start);
				end = move(end);
				selected = match.id;
			}
			if (!selected) return;
			setClosed(String(selected));
			onChange({ ...updated, start, end, activeFormats: [] });
			if (cards.length) insertCards(cards);
		}

		const editorText = value.text;
		const canAutoTag = supported && !mode && !isActive && Number.isInteger(value.start) &&
			!(mention && !show) && /(?:^|[\s([{“"‘',;:])@\s*\+?\s*[\p{L}\p{N}]/u.test(editorText);
		ctx.current = { show, results, position, mention, mentionKey, insert, editorText, applyMatches,
			navigated: choice.query === mentionKey };
		useEffect(() => {
			if (!canAutoTag) return;
			const abort = new AbortController();
			const timer = setTimeout(async () => {
				try {
					const matches = await wp.apiFetch({
						path: '/blogmerch/v1/resolve-mentions', method: 'POST', data: { text: editorText }, signal: abort.signal,
					});
					if (!abort.signal.aborted && ctx.current.editorText === editorText) ctx.current.applyMatches(matches);
				} catch {
					// A draft can still be saved and resolved even when the editor request fails.
				}
			}, 750);
			return () => {
				clearTimeout(timer);
				abort.abort();
			};
		}, [canAutoTag, editorText]);
		useEffect(() => {
			const host = contentRef.current;
			if (!host || !supported) return;
			const onKey = (event) => {
				const state = ctx.current;
				if (!state.show || event.isComposing || event.ctrlKey || event.metaKey || event.altKey) return;
				const { items } = state.results;
				if (event.key === 'Escape') {
					event.preventDefault();
					event.stopImmediatePropagation();
					setDismissed(state.mentionKey);
				} else if (items.length && ['ArrowUp', 'ArrowDown', 'Enter'].includes(event.key)) {
					if (event.key === 'Enter') {
						const exact = items.filter((item) => item.name.localeCompare(state.mention.query, undefined, { sensitivity: 'base' }) === 0);
						const selected = state.navigated || items.length === 1 ? items[state.position] : exact.length === 1 ? exact[0] : null;
						if (!selected) return;
						event.preventDefault();
						event.stopImmediatePropagation();
						state.insert(selected);
						return;
					}
					event.preventDefault();
					event.stopImmediatePropagation();
					setChoice({ query: state.mentionKey, index: (state.position + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length });
				}
			};
			const onClick = (event) => {
				if (event.target.closest?.('a[data-blogmerch-product]')) {
					event.preventDefault();
					setClosed('');
				}
			};
			host.addEventListener('keydown', onKey, true);
			host.addEventListener('click', onClick);
			return () => {
				host.removeEventListener('keydown', onKey, true);
				host.removeEventListener('click', onClick);
			};
		}, [contentRef.current, supported]);

		useEffect(() => {
			if (!show || !contentRef.current) return;
			const host = contentRef.current;
			const attrs = { 'aria-controls': listId, 'aria-expanded': 'true', 'aria-autocomplete': 'list' };
			if (results.items.length) attrs['aria-activedescendant'] = listId + '-' + position;
			const previous = Object.fromEntries(Object.keys(attrs).map((key) => [key, host.getAttribute(key)]));
			Object.entries(attrs).forEach(([key, val]) => host.setAttribute(key, val));
			return () => Object.entries(previous).forEach(([key, val]) => val === null ? host.removeAttribute(key) : host.setAttribute(key, val));
		}, [show, listId, position, results.items.length, contentRef.current]);

		if (!supported) return null;
		const editing = isActive && activeItem && closed !== String(id);
		return h(Fragment, null,
			h(RichTextToolbarButton, { icon: 'tag', title: __('BlogMerch product tag', 'wpoverdrive-blogmerch'), isActive, onClick: () => {
				setClosed('');
				setMode(isActive ? 'layout' : 'insert');
			} }),
			show && h(Popover, { anchor, focusOnMount: false, placement: 'bottom-start', className: 'bm-editor-popover',
				onClose: () => setDismissed(mentionKey) },
				h('div', { className: 'bm-mention' },
					h('div', { className: 'bm-popover-heading' }, brand(), h('strong', null, __('Products', 'wpoverdrive-blogmerch'))),
					h(Options, { result: results, select: insert, active: position, keyboard: true, listId }),
					h('small', { className: 'bm-keys' }, __('↑ ↓ Navigate · Enter Insert · Esc Dismiss', 'wpoverdrive-blogmerch')))),
			editing && !mode && h(Popover, { anchor, focusOnMount: false, placement: 'bottom-start', className: 'bm-editor-popover',
				onClose: () => setClosed(String(id)) },
				h('div', { className: 'bm-tag-details' },
					h('div', { className: 'bm-popover-heading' }, image(activeItem) || brand(), h('strong', null, activeItem.name)),
					activeItem.archived && h('p', null, __('This product is archived.', 'wpoverdrive-blogmerch')),
					missing && h('p', null, __('This product is no longer in the library.', 'wpoverdrive-blogmerch')),
					h('a', { href: activeItem.url, target: '_blank', rel: 'noopener noreferrer', className: 'bm-full-link' }, activeItem.url),
					h('div', { className: 'bm-tag-actions' },
						h(Button, { variant: 'secondary', onClick: () => setMode('replace') }, __('Change product', 'wpoverdrive-blogmerch')),
						h(Button, { variant: 'secondary', onClick: () => {
							const range = tagRange(value, activeAttributes.placement);
							onChange(rich.removeFormat(value, formatName, range.start, range.end));
							setClosed(String(id));
						} }, __('Remove tag', 'wpoverdrive-blogmerch')),
						h(Button, { variant: 'primary', onClick: () => setMode('layout') }, __('Choose layout', 'wpoverdrive-blogmerch'))))),
			(mode === 'insert' || mode === 'replace') && h(Modal, { title: __('Choose a product', 'wpoverdrive-blogmerch'), onRequestClose: () => setMode('') }, h(Search, { select: insert })),
			mode === 'layout' && activeItem && h(LayoutChooser, { item: activeItem, current, choose: chooseLayout, close: () => setMode(''),
				allowCards: Boolean(item) && wp.data.select(editorStore).canInsertBlockType(cardName, wp.data.select(editorStore).getBlockRootClientId(clientId)) }));
	}

	const formatSettings = {
		title: __('BlogMerch product tag', 'wpoverdrive-blogmerch'),
		tagName: 'a',
		className: 'blogmerch-tag',
		attributes: { url: 'href', product: 'data-blogmerch-product', productName: 'data-blogmerch-name', presentation: 'data-blogmerch-layout', placement: 'data-blogmerch-placement', hideEditorPick: 'data-blogmerch-hide-editor-pick' },
		edit: TagEditor,
	};
	rich.registerFormatType(formatName, formatSettings);

	function EditCard({ attributes, setAttributes }) {
		const props = useBlockProps({ className: 'bm-card-editor' });
		const [mode, setMode] = useState('');
		const { item, missing } = useProduct(attributes.productId);
		const selected = item || attributes.snapshot;
		const choose = (product) => {
			const proposed = isCard(product.defaultLayout || 'inline') && available.includes(product.defaultLayout) ? product.defaultLayout : 'compact';
			setAttributes({
				productId: product.id, placementId: attributes.placementId || idForPlacement(),
				snapshot: snapshotOf(product),
				...(!attributes.productId ? { layout: proposed, appearance: {}, hideEditorPick: Boolean(product.hideEditorPick) } : {}),
			});
			setMode('');
		};
		return h('div', props, !attributes.productId
			? h('div', { className: 'bm-card-empty' },
				h('div', { className: 'bm-popover-heading' }, brand(), h('strong', null, __('Product Card', 'wpoverdrive-blogmerch'))),
				h(Search, { select: choose }))
			: h(Card, { item: selected, layout: attributes.layout, appearance: attributes.appearance }),
			h(InspectorControls, null,
				h(wp.components.PanelBody, { title: __('Product card', 'wpoverdrive-blogmerch') },
					item?.archived && h('p', null, __('This product is archived.', 'wpoverdrive-blogmerch')),
					missing && h('p', null, __('This product is no longer in the library. The saved card remains visible.', 'wpoverdrive-blogmerch')),
					selected?.url && h('a', { className: 'bm-full-link', href: selected.url, target: '_blank', rel: 'noopener noreferrer' }, selected.url),
					h('div', { className: 'bm-card-controls' },
						h(Button, { variant: 'secondary', onClick: () => setMode('product') }, __('Change product', 'wpoverdrive-blogmerch')),
						selected?.name && h(Button, { variant: 'secondary', onClick: () => setMode('layout') }, __('Choose layout', 'wpoverdrive-blogmerch')))),
				wp.hooks.applyFilters('blogmerch.cardControls.v1', null, { attributes, setAttributes })),
			mode === 'product' && h(Modal, { title: __('Choose a product', 'wpoverdrive-blogmerch'), onRequestClose: () => setMode('') }, h(Search, { select: choose })),
			mode === 'layout' && h(LayoutChooser, { item: selected, current: attributes.layout, cardsOnly: true,
				choose: (layout) => { setAttributes({ layout }); setMode(''); }, close: () => setMode('') }));
	}

	registerBlockType(cardName, {
		apiVersion: 3,
		title: __('Product Card', 'wpoverdrive-blogmerch'),
		description: __('Display a product from the BlogMerch library.', 'wpoverdrive-blogmerch'),
		icon: 'tag',
		category: 'widgets',
		attributes: {
			productId: { type: 'integer', default: 0 },
			placementId: { type: 'string', default: '' },
			layout: { type: 'string', default: 'horizontal' },
			snapshot: { type: 'object', default: {} },
			appearance: { type: 'object', default: {} },
			hideEditorPick: { type: 'boolean', default: false },
		},
		supports: { html: false },
		edit: EditCard,
		save: ({ attributes }) => attributes.snapshot?.url && attributes.snapshot.name
			? h('div', useBlockProps.save(), h(Card, { item: attributes.snapshot, layout: attributes.layout, appearance: attributes.appearance, interactive: true }))
			: null,
	});
})();
