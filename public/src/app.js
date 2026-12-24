// SPDX-FileCopyrightText: 2026 Cookbook contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

document.querySelector('[data-print]')?.addEventListener('click', () => window.print());

const shareLink = document.querySelector('[data-share-link]');
if (shareLink) {
	shareLink.value = new URL(shareLink.value, window.location.href).href;
	shareLink.addEventListener('focus', () => shareLink.select());
}

const servings = document.querySelector('[data-servings]');
if (servings) {
	const original = Number(servings.dataset.servings);
	const status = document.querySelector('[data-scaling-status]');
	const ingredients = [...document.querySelectorAll('[data-ingredient]')];
	const format = new Intl.NumberFormat('fr', { maximumFractionDigits: 2 });
	servings.addEventListener('input', () => {
		const quantity = Number(servings.value);
		if (!Number.isInteger(quantity) || quantity < 1 || quantity > 10000) return;
		let unchanged = 0;
		for (const item of ingredients) {
			const text = item.dataset.ingredient;
			const match = text.match(/^(\s*)((?:\d+\s+)?\d+\/\d+|\d+(?:[.,]\d+)?)(?=\s|$)/);
			if (!match) {
				item.textContent = text;
				unchanged++;
				continue;
			}
			const number = match[2].split(/\s+/).reduce((sum, part) => {
				if (!part.includes('/')) return sum + Number(part.replace(',', '.'));
				const [numerator, denominator] = part.split('/').map(Number);
				return sum + (denominator ? numerator / denominator : NaN);
			}, 0);
			if (!Number.isFinite(number)) {
				item.textContent = text;
				unchanged++;
				continue;
			}
			item.textContent = match[1] + format.format(number * quantity / original) + text.slice(match[0].length);
		}
		status.textContent = quantity !== original && unchanged
			? 'Certaines quantités n’ont pas pu être recalculées.'
			: '';
	});
}

document.querySelectorAll('[data-timer]').forEach((button) => {
	const parts = button.dataset.timer.split(':').map(Number);
	const duration = parts[0] * 3600 + parts[1] * 60 + (parts[2] || 0);
	const status = button.parentElement.querySelector('[data-timer-status]');
	let interval;
	button.addEventListener('click', () => {
		if (interval) {
			clearInterval(interval);
			interval = undefined;
			button.textContent = 'Démarrer le minuteur';
			status.textContent = '';
			return;
		}
		const deadline = Date.now() + duration * 1000;
		button.textContent = 'Arrêter le minuteur';
		const update = () => {
			const remaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
			if (remaining === 0) {
				clearInterval(interval);
				interval = undefined;
				button.textContent = 'Démarrer le minuteur';
				status.textContent = 'Temps écoulé !';
				return;
			}
			const hours = Math.floor(remaining / 3600);
			const minutes = Math.floor(remaining % 3600 / 60);
			const seconds = remaining % 60;
			status.textContent = `${hours}:${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
		};
		interval = setInterval(update, 1000);
		update();
	});
});
