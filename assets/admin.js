(() => {
	'use strict';

	const form = document.querySelector('.bm-product-form');
	if (!form) return;

	const { __ } = wp.i18n;
	const name = form.elements.name;
	const url = form.elements.product_url;
	const description = form.elements.description;
	const fetchDetails = form.elements.fetch_details;
	const imageId = form.elements.image_id;
	const manualImage = form.elements.manual_image;
	const manualDescription = form.elements.manual_description;
	const status = form.querySelector('[data-bm-preview-status]');
	let ownImage = form.dataset.savedImage;
	let metadata = { image: form.dataset.savedImage, description: form.dataset.savedDescription };
	let request;

	function validLink(value) {
		try {
			const parsed = new URL(value);
			return parsed.protocol === 'https:' && !parsed.username && !parsed.password;
		} catch {
			return false;
		}
	}

	function render() {
		const link = url.value.trim();
		const hasPreview = Boolean(name.value.trim() || validLink(link));
		const image = manualImage.value === '1' ? ownImage : metadata.image;
		const copy = manualDescription.value === '1' ? description.value : metadata.description;
		form.querySelector('[data-bm-empty]').hidden = hasPreview;
		form.querySelector('[data-bm-card]').hidden = !hasPreview;
		form.querySelector('[data-bm-options]').hidden = !hasPreview;
		form.querySelector('[data-bm-title]').textContent = name.value.trim() || __('Your product', 'wpoverdrive-blogmerch');
		form.querySelector('[data-bm-description]').textContent = copy || '';
		const thumb = form.querySelector('[data-bm-image]');
		form.querySelector('[data-bm-image-area]').hidden = !image;
		if (image) thumb.src = image;
		else thumb.removeAttribute('src');
		const destination = form.querySelector('[data-bm-destination]');
		destination.hidden = !validLink(link);
		if (validLink(link)) destination.href = link;
		else destination.removeAttribute('href');
	}

	async function fetchPreview() {
		cancelPending();
		const value = url.value.trim();
		resetPreview();
		if (!fetchDetails.checked || !validLink(value)) return;
		status.textContent = __('Checking the product page…', 'wpoverdrive-blogmerch');
		request = new AbortController();
		const signal = request.signal;
		try {
			const result = await wp.apiFetch({ path: '/blogmerch/v1/preview', method: 'POST', data: { url: value, consent: true }, signal });
			if (signal.aborted) return;
			metadata = result;
			status.textContent = metadata.image || metadata.imageAvailable || metadata.description
				? __('From the product page', 'wpoverdrive-blogmerch')
				: __('No preview available. You can still save.', 'wpoverdrive-blogmerch');
		} catch {
			if (signal.aborted) return;
			status.textContent = __('No preview available. You can still save.', 'wpoverdrive-blogmerch');
		}
		render();
	}

	function cancelPending() {
		if (request) request.abort();
	}

	function resetPreview() {
		const value = url.value.trim();
		url.setCustomValidity(value && !validLink(value) ? __('Enter a valid HTTPS product link.', 'wpoverdrive-blogmerch') : '');
		fetchDetails.disabled = !validLink(value);
		metadata = value === form.dataset.savedUrl ? { image: form.dataset.savedImage, description: form.dataset.savedDescription } : {};
		status.textContent = '';
		render();
	}

	name.addEventListener('input', render);
	url.addEventListener('input', () => {
		cancelPending();
		fetchDetails.checked = false;
		resetPreview();
	});
	fetchDetails.addEventListener('change', fetchPreview);
	description.addEventListener('input', () => {
		manualDescription.value = '1';
		render();
	});
	form.addEventListener('submit', cancelPending);

	form.querySelector('[data-bm-upload]')?.addEventListener('click', () => {
		const frame = wp.media({ title: __('Choose a product image', 'wpoverdrive-blogmerch'), library: { type: 'image' }, multiple: false });
		frame.on('select', () => {
			const selected = frame.state().get('selection').first().toJSON();
			imageId.value = selected.id;
			manualImage.value = '1';
			ownImage = selected.sizes?.medium?.url || selected.url;
			render();
		});
		frame.open();
	});

	const editDescription = form.querySelector('[data-bm-edit-description]');
	editDescription.addEventListener('click', () => {
		form.querySelector('#bm-description-field').hidden = false;
		editDescription.setAttribute('aria-expanded', 'true');
		if (manualDescription.value !== '1') description.value = metadata.description || '';
		description.focus();
	});

	resetPreview();
})();
