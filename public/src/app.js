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

const listSources = [...document.querySelectorAll('[data-list-source]')];
if (listSources.length) {
	const editors = listSources.map((source) => {
		const entries = JSON.parse(source.dataset.entries);
		const name = source.name;
		const isInstructions = name === 'instructions';
		const label = source.previousElementSibling;
		const group = document.createElement('fieldset');
		group.className = 'list-editor';
		const legend = document.createElement('legend');
		legend.textContent = label.textContent;
		const list = document.createElement('ul');
		list.className = 'list-editor-items';
		const add = document.createElement('button');
		add.type = 'button';
		add.className = 'secondary list-editor-add';
		add.textContent = '＋ Ajouter';
		group.append(legend, list, add);

		function updateRows() {
			const rows = [...list.children];
			rows.forEach((row, index) => {
				const number = index + 1;
				const field = row.querySelector('[data-list-field]');
				field.setAttribute('aria-label', `${isInstructions ? 'Étape' : name === 'ingredients' ? 'Ingrédient' : 'Ustensile'} ${number}`);
				if (isInstructions) row.querySelector('.step-number').textContent = `${number}.`;
				row.querySelector('[data-list-action="up"]').disabled = index === 0;
				row.querySelector('[data-list-action="down"]').disabled = index === rows.length - 1;
			});
		}

		function addRow(entry = { value: '', origin: '' }, before = null) {
			const row = document.createElement('li');
			row.className = 'list-editor-row';
			if (isInstructions) {
				const number = document.createElement('span');
				number.className = 'step-number';
				number.setAttribute('aria-hidden', 'true');
				row.append(number);
			}
			const field = document.createElement(isInstructions || /[\r\n]/.test(entry.value) ? 'textarea' : 'input');
			if (field.tagName === 'TEXTAREA') field.rows = isInstructions ? 3 : 1;
			else field.type = 'text';
			field.name = `${name}_items[]`;
			field.dataset.listField = '';
			field.value = entry.value;
			const origin = document.createElement('input');
			origin.type = 'hidden';
			origin.name = `${name}_origins[]`;
			origin.value = entry.origin;
			const controls = document.createElement('div');
			controls.className = 'list-editor-controls';
			for (const [action, text, title] of [
				['up', '↑', 'Monter'],
				['down', '↓', 'Descendre'],
				['insert', '＋', 'Insérer au-dessus'],
				['delete', '×', 'Supprimer'],
			]) {
				const button = document.createElement('button');
				button.type = 'button';
				button.className = 'secondary';
				button.dataset.listAction = action;
				button.textContent = text;
				button.title = title;
				button.setAttribute('aria-label', title);
				controls.append(button);
			}
			row.append(field, origin, controls);
			list.insertBefore(row, before);
			updateRows();
			return field;
		}

		list.addEventListener('click', (event) => {
			const button = event.target.closest('[data-list-action]');
			if (!button) return;
			const row = button.closest('li');
			switch (button.dataset.listAction) {
			case 'up':
				if (row.previousElementSibling) list.insertBefore(row, row.previousElementSibling);
				updateRows();
				button.focus();
				break;
			case 'down':
				if (row.nextElementSibling) list.insertBefore(row.nextElementSibling, row);
				updateRows();
				button.focus();
				break;
			case 'insert':
				addRow(undefined, row).focus();
				break;
			case 'delete': {
				const next = row.nextElementSibling || row.previousElementSibling;
				row.remove();
				updateRows();
				(next ? next.querySelector('[data-list-field]') : add).focus();
				break;
			}
			}
		});
		add.addEventListener('click', () => addRow().focus());
		list.addEventListener('keydown', (event) => {
			if (!event.target.matches('[data-list-field]') || event.key !== 'Enter' || event.shiftKey || event.ctrlKey || event.altKey || event.metaKey || event.repeat || event.isComposing) return;
			event.preventDefault();
			const next = event.target.closest('li').nextElementSibling;
			(next ? next.querySelector('[data-list-field]') : addRow()).focus();
		});
		list.addEventListener('paste', (event) => {
			if (!event.target.matches('[data-list-field]') || !event.clipboardData) return;
			const pasted = event.clipboardData.getData('text/plain').split(/\r\n|\r|\n/).filter((line) => line.trim() !== '');
			if (pasted.length < 2) return;
			event.preventDefault();
			let prefix = pasted[0];
			for (const line of pasted.slice(1)) {
				while (!line.startsWith(prefix)) prefix = prefix.slice(0, -1);
			}
			const punctuation = prefix.match(/^[\s\p{P}\p{S}]*/u)[0].length;
			const values = pasted.map((line) => line.slice(punctuation).trim().replace(/\s+/g, ' '));
			const row = event.target.closest('li');
			const before = row.nextElementSibling;
			if (event.target.value.trim() === '') event.target.value = values.shift();
			let last = event.target;
			for (const value of values) last = addRow({ value, origin: '' }, before);
			last.focus();
		});
		for (const entry of entries) addRow(entry);
		if (!entries.length) addRow();
		return { source, label, group };
	});

	const marker = document.createElement('input');
	marker.type = 'hidden';
	marker.name = 'list_fields_present';
	marker.value = '1';
	listSources[0].form.prepend(marker);
	for (const { source, label, group } of editors) {
		source.after(group);
		source.disabled = true;
		source.hidden = true;
		label.hidden = true;
	}
}
// Visionneuse d'images (Lightbox)
document.querySelectorAll('.zoomable-image').forEach(image => {
    function openLightbox() {
        if (document.querySelector('.image-lightbox')) return;

        const lightbox = document.createElement('div');
        lightbox.className = 'image-lightbox';
        lightbox.setAttribute('role', 'dialog');
        lightbox.setAttribute('aria-modal', 'true');
        lightbox.setAttribute('aria-label', 'Image agrandie');

        const enlargedImage = document.createElement('img');
        enlargedImage.src = image.src;
        enlargedImage.alt = image.alt;

        const closeButton = document.createElement('button');
        closeButton.type = 'button';
        closeButton.innerHTML = '&times;';
        closeButton.setAttribute('aria-label', 'Fermer');

        function closeLightbox() {
            lightbox.remove();
            document.removeEventListener('keydown', handleKeydown);
            image.focus();
        }

        function handleKeydown(event) {
            if (event.key === 'Escape') {
                closeLightbox();
            }
        }

        closeButton.addEventListener('click', closeLightbox);

        lightbox.addEventListener('click', event => {
            if (event.target === lightbox) {
                closeLightbox();
            }
        });

        lightbox.append(closeButton, enlargedImage);
        document.body.appendChild(lightbox);

        document.addEventListener('keydown', handleKeydown);
        closeButton.focus();
    }

    image.addEventListener('click', openLightbox);

    image.addEventListener('keydown', event => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            openLightbox();
        }
    });
});

document.addEventListener('DOMContentLoaded', () => {
    const nutrition = document.querySelector('[data-nutrition]');

    if (!nutrition) return;

    const form = nutrition.closest('form');
    const submitButton = form.querySelector('button[type="submit"]');
    const errorElement = document.querySelector('[data-nutrition-error]');

    function validateNutrition() {
        const lines = nutrition.value.split(/\r?\n/);

        const invalidLines = lines
            .map((line, index) => ({
                line: line.trim(),
                number: index + 1
            }))
            .filter(item => {
                if (item.line === '') return false;

                const separator = item.line.indexOf(':');

                if (separator <= 0) return true;

                const name = item.line.substring(0, separator).trim();
                const value = item.line.substring(separator + 1).trim();

                return name === '' || value === '';
            });

        if (invalidLines.length > 0) {
            errorElement.textContent =
                'Format incorrect aux lignes : ' +
                invalidLines.map(item => item.number).join(', ') +
                '. Utilisez le format « nom : valeur ».';

            nutrition.setCustomValidity('Informations nutritionnelles invalides.');

            submitButton.disabled = true;
            submitButton.title = 'Corrigez les informations nutritionnelles avant de continuer.';

            nutrition.classList.add('invalid');

            return false;
        }

        errorElement.textContent = '';
        nutrition.setCustomValidity('');

        submitButton.disabled = false;
        submitButton.title = '';

        nutrition.classList.remove('invalid');

        return true;
    }

    nutrition.addEventListener('input', validateNutrition);

    form.addEventListener('submit', event => {
        if (!validateNutrition()) {
            event.preventDefault();
            nutrition.focus();
        }
    });

    // Vérification initiale, notamment lors de la modification
    // d'une recette contenant déjà des informations incorrectes.
    validateNutrition();
});

document.querySelectorAll('.show-tags').forEach(button => {
    button.addEventListener('click', () => {
        const hiddenTags = button.previousElementSibling;
        const expanded = button.getAttribute('aria-expanded') === 'true';

        hiddenTags.hidden = expanded;
        button.setAttribute('aria-expanded', String(!expanded));

        button.textContent = expanded
            ? `Afficher la suite (${hiddenTags.querySelectorAll('a').length})`
            : 'Réduire les tags';
    });
});
