(() => {
	'use strict';

	const sort = document.querySelector('#bm-sort');
	sort?.addEventListener('change', () => sort.form.requestSubmit());

	const dialog = document.querySelector('.bm-layout-dialog');
	if (!dialog || typeof dialog.showModal !== 'function') return;

	const form = dialog.querySelector('form');
	const fieldset = dialog.querySelector('fieldset');
	const options = Array.from(form.elements.layout);
	const save = form.querySelector('[type="submit"]');
	const preview = dialog.querySelector('[data-bm-layout-preview]');
	const proPreview = dialog.querySelector('[data-bm-pro-preview]');
	const previewTitle = dialog.querySelector('[data-bm-preview-layout]');
	const message = dialog.querySelector('[data-bm-layout-message]');
	const badge = form.elements.showEditorPick;
	const badgeControl = dialog.querySelector('[data-bm-badge-control]');
	const badgeNotes = dialog.querySelectorAll('[data-bm-badge-note]');
	const status = document.querySelector('[data-bm-layout-status]');
	const closeButtons = dialog.querySelectorAll('[data-bm-layout-close]');
	let trigger;
	let request;
	let previews;
	let savedLayout;
	let savedBadge = false;
	let canToggleBadge = false;
	let previewLayout;
	let selection;
	let available = [];
	let saving = false;

	const path = () => '/blogmerch/v1/products/' + Number(trigger.dataset.bmProduct) + '/default-layout';
	const option = (layout) => options.find(input => input.value === layout);
	const label = (layout) => option(layout).closest('label').querySelector('[data-bm-layout-name]').textContent;

	function updateBadge() {
		preview.querySelectorAll('.blogmerch-editor-pick').forEach(strip => {
			strip.hidden = !badge.checked;
		});
		badge.disabled = saving || !canToggleBadge || !available.includes(previewLayout);
		save.disabled = saving || !previews || !available.includes(previewLayout) ||
			(savedLayout === selection && (!canToggleBadge || savedBadge === badge.checked));
	}

	function choose(layout) {
		previewLayout = layout;
		const locked = !available.includes(layout);
		if (!locked) selection = layout;
		form.elements.layout.value = selection || savedLayout;
		previewTitle.textContent = label(layout);
		preview.innerHTML = previews?.[layout] || '';
		preview.hidden = !previews;
		preview.querySelectorAll('a').forEach(link => { link.tabIndex = -1; });
		proPreview.hidden = !previews || !locked;
		updateBadge();
	}

	function updateRow(layout) {
		trigger.dataset.bmLayout = layout;
		trigger.querySelector('span').textContent = label(layout);
		options.forEach(input => {
			input.closest('label').querySelector('[data-bm-saved-badge]').hidden = input.value !== layout;
		});
	}

	async function open(button) {
		request?.abort();
		trigger = button;
		previews = null;
		badgeControl.hidden = true;
		badge.checked = false;
		canToggleBadge = false;
		savedLayout = button.dataset.bmLayout;
		selection = savedLayout;
		status.textContent = '';
		message.textContent = dialog.dataset.loading;
		dialog.querySelector('[data-bm-layout-product]').textContent = button.dataset.bmName;
		fieldset.disabled = true;
		updateRow(savedLayout);
		choose(savedLayout);
		dialog.showModal();
		const abort = new AbortController();
		request = abort;
		try {
			const result = await wp.apiFetch({ path: path(), signal: abort.signal });
			if (abort.signal.aborted) return;
			savedLayout = result.layout;
			selection = savedLayout;
			available = result.availableLayouts;
			previews = result.previews;
			savedBadge = result.showEditorPick;
			badge.checked = savedBadge;
			canToggleBadge = result.editorPickEnabled && result.canHideEditorPick;
			const messageType = result.editorPickEnabled ? (canToggleBadge ? 'pro' : 'free') : 'off';
			badgeNotes.forEach(note => { note.hidden = note.dataset.bmBadgeNote !== messageType; });
			badgeControl.hidden = false;
			updateRow(savedLayout);
			choose(savedLayout);
			message.textContent = '';
			fieldset.disabled = false;
			if (document.activeElement === closeButtons[0]) option(savedLayout).focus();
		} catch {
			if (!abort.signal.aborted) message.textContent = dialog.dataset.loadError;
		}
	}

	document.querySelectorAll('.bm-layout-trigger').forEach(button => {
		button.disabled = false;
		button.addEventListener('click', () => open(button));
	});
	closeButtons.forEach(button => button.addEventListener('click', () => dialog.close()));
	dialog.addEventListener('cancel', (event) => {
		if (saving) event.preventDefault();
	});
	dialog.addEventListener('close', () => {
		if (dialog.open) return;
		request?.abort();
		trigger?.focus();
	});
	fieldset.addEventListener('change', () => {
		message.textContent = '';
		choose(form.elements.layout.value);
	});
	options.forEach(input => input.addEventListener('click', () => {
		if (selection === input.value) choose(input.value);
	}));
	badge.addEventListener('change', updateBadge);
	preview.addEventListener('click', (event) => {
		if (event.target.closest('a')) event.preventDefault();
	});
	form.addEventListener('submit', async (event) => {
		event.preventDefault();
		if (save.disabled) return;
		const layout = form.elements.layout.value;
		const data = { layout };
		if (canToggleBadge && savedBadge !== badge.checked) data.showEditorPick = badge.checked;
		saving = true;
		badge.disabled = true;
		fieldset.disabled = true;
		save.disabled = true;
		closeButtons.forEach(button => { button.disabled = true; });
		try {
			const result = await wp.apiFetch({ path: path(), method: 'POST', data });
			updateRow(result.layout);
			status.textContent = dialog.dataset.saved;
			dialog.close();
		} catch {
			message.textContent = dialog.dataset.saveError;
		} finally {
			saving = false;
			updateBadge();
			fieldset.disabled = false;
			closeButtons.forEach(button => { button.disabled = false; });
		}
	});
})();
