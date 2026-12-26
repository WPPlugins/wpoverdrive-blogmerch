(() => {
	'use strict';

	const guide = document.querySelector('.bm-agent-guide');
	const button = guide?.querySelector('[data-bm-copy-prompt]');
	if (!button) return;

	const state = guide.querySelector('[data-bm-copy-status]');
	const textarea = guide.querySelector('[data-bm-prompt-text]');
	button.hidden = false;

	button.addEventListener('click', async () => {
		button.disabled = true;
		state.textContent = '';
		const current = wp.apiFetch({ path: '/blogmerch/v1/agent-prompt', cache: 'no-store' });
		// Start writing in the click event so browsers that require user activation can copy fresh data.
		let writing;
		if (window.ClipboardItem && navigator.clipboard?.write) {
			try {
				const blob = current.then(({ prompt, count }) => {
					if (!count) throw new Error('Empty catalog');
					return new Blob([prompt], { type: 'text/plain' });
				});
				blob.catch(() => {});
				writing = navigator.clipboard.write([new ClipboardItem({ 'text/plain': blob })])
					.then(() => true, () => false);
			} catch {
				// ClipboardItem is unavailable in some browser contexts.
			}
		}

		try {
			const { prompt, count } = await current;
			if (!count) {
				state.textContent = guide.dataset.empty;
				return;
			}
			textarea.value = prompt;
			let copied = await writing;
			if (!copied && navigator.clipboard?.writeText) {
				try {
					await navigator.clipboard.writeText(prompt);
					copied = true;
				} catch {
					// The text remains available for manual copying.
				}
			}
			if (!copied) {
				const manual = guide.querySelector('[data-bm-manual-copy]');
				if (manual) manual.hidden = false;
				textarea.focus();
				textarea.select();
			}
			state.textContent = copied ? guide.dataset.copySuccess : guide.dataset.copyFailed;
		} catch {
			state.textContent = guide.dataset.fetchFailed;
		} finally {
			button.disabled = false;
		}
	});
})();
