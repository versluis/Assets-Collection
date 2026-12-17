/*
 * Searchable item list for single Asset posts.
 * The manifest can be over a megabyte, so it's only fetched when the list is opened.
 * Everything from the manifest is added as text, never as HTML.
 */
(function () {
	var box = document.querySelector('.asset-catalog__items');
	if (!box || !window.fetch) {
		return;
	}

	var PAGE = 100;
	var TIERS = { prop: 'Props', material: 'Materials', texture: 'Textures', helper: 'Other' };
	var target = box.querySelector('.asset-catalog__items-list');
	var started = false;
	// ?item=popcorn, from the prop search: open the list with that search
	var params = new URLSearchParams(window.location.search);
	var linked = params.get('item') || '';
	var linkedTier = params.get('type') || '';

	function el(tag, className, text) {
		var node = document.createElement(tag);
		if (className) {
			node.className = className;
		}
		if (text) {
			node.textContent = text;
		}
		return node;
	}

	function build(items) {
		// search text once per item, with SM_Film_Reel split into words as well
		items.forEach(function (item) {
			item.title = [item.name, (item.name || '').replace(/_/g, ' '), item.label].join(' ').toLowerCase();
			item.search = [item.title, item.description, item.category, (item.tags || []).join(' ')].join(' ').toLowerCase();
		});

		var controls = el('div', 'asset-items__controls');
		var input = el('input');
		input.type = 'search';
		input.placeholder = 'Search, e.g. chair or film reel';
		input.setAttribute('aria-label', 'Search the items in this pack');

		var select = el('select');
		select.setAttribute('aria-label', 'Type of item');
		Object.keys(TIERS).concat('').forEach(function (tier) {
			var total = tier ? items.filter(function (item) { return item.tier === tier; }).length : items.length;
			if (total) {
				var option = el('option', '', (TIERS[tier] || 'Everything') + ' (' + total.toLocaleString() + ')');
				option.value = tier;
				select.appendChild(option);
			}
		});

		var count = el('p', 'asset-items__count');
		count.setAttribute('role', 'status');
		var list = el('ul', 'asset-items__results');
		var more = el('button', 'asset-items__more', 'Show more');
		more.type = 'button';

		var matches = [];
		var shown = 0;

		function showMore() {
			matches.slice(shown, shown + PAGE).forEach(function (item) {
				var row = el('li');
				row.appendChild(el('strong', '', item.label || item.name));
				if (item.label) {
					row.appendChild(el('code', '', item.name));
				}
				if (item.description) {
					row.appendChild(el('p', '', item.description));
				}
				list.appendChild(row);
			});
			shown = Math.min(shown + PAGE, matches.length);
			more.hidden = shown >= matches.length;
		}

		function update() {
			var words = input.value.toLowerCase().split(/\s+/).filter(Boolean);
			function all(text) {
				return words.every(function (word) { return text.indexOf(word) !== -1; });
			}
			matches = items.filter(function (item) {
				return (!select.value || item.tier === select.value) && all(item.search);
			});
			if (words.length) {
				// name and label matches first; sort() keeps the order within each group
				matches.sort(function (a, b) { return all(b.title) - all(a.title); });
			}
			count.textContent = matches.length.toLocaleString() + (matches.length === 1 ? ' item' : ' items');
			list.textContent = '';
			list.scrollTop = 0;
			shown = 0;
			showMore();
		}

		input.addEventListener('input', update);
		select.addEventListener('change', update);
		more.addEventListener('click', showMore);

		controls.appendChild(input);
		controls.appendChild(select);
		target.textContent = '';
		[controls, count, list, more].forEach(function (node) { target.appendChild(node); });
		if (linked) {
			input.value = linked;
			if (linkedTier && select.querySelector('option[value="' + CSS.escape(linkedTier) + '"]')) {
				select.value = linkedTier;
			}
		}
		update();
	}

	box.addEventListener('toggle', function () {
		if (!box.open || started) {
			return;
		}
		started = true;
		target.textContent = 'Loading…';
		fetch(box.dataset.manifest)
			.then(function (response) {
				if (!response.ok) {
					throw new Error('HTTP ' + response.status);
				}
				return response.json();
			})
			.then(function (manifest) { build(manifest.items); })
			.catch(function () {
				started = false; // closing and reopening tries again
				target.textContent = 'The item list couldn\'t be loaded. You can still open the file below.';
			});
	});

	if (linked) {
		box.open = true; // fires the toggle event above
		box.scrollIntoView();
	}
})();
