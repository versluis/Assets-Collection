/*
 * [prop_search]: search the items of every pack through /assets-data/v1/props.
 * The search is kept in the address (?prop=popcorn), so it can be bookmarked and the
 * back button works. Everything from the server is added as text, never as HTML.
 */
(function () {
	var TYPES = [['prop', 'Props'], ['material', 'Materials'], ['texture', 'Textures'], ['helper', 'Other'], ['all', 'Everything']];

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

	function plural(number, word) {
		return number.toLocaleString() + ' ' + word + (number === 1 ? '' : 's');
	}

	document.querySelectorAll('.prop-search').forEach(function (box) {
		var controls = el('div', 'asset-items__controls');
		var input = el('input');
		input.type = 'search';
		input.placeholder = 'Search every pack, e.g. popcorn or film reel';
		input.setAttribute('aria-label', 'Search the items in every pack');
		input.maxLength = 100;
		var select = el('select');
		select.setAttribute('aria-label', 'Type of item');
		TYPES.forEach(function (type) {
			var option = el('option', '', type[1]);
			option.value = type[0];
			select.appendChild(option);
		});
		var count = el('p', 'asset-items__count');
		count.setAttribute('role', 'status');
		var list = el('ul', 'asset-items__results');
		var more = el('button', 'asset-items__more', 'Show more');
		more.type = 'button';
		more.hidden = true;

		var page = 0;
		var request = 0; // only the newest search may fill the list
		var timer;

		function show(item) {
			var row = el('li');
			row.appendChild(el('strong', '', item.label || item.names[0]));
			if (item.label) {
				row.appendChild(el('code', '', item.names.join(', ')));
			}
			if (item.description) {
				row.appendChild(el('p', '', item.description));
			}
			var link = el('a', 'prop-search__pack', item.pack);
			var url = new URL(item.link);
			url.searchParams.set('item', input.value.trim());
			url.searchParams.set('type', item.tier);
			link.href = url.href;
			row.appendChild(link);
			list.appendChild(row);
		}

		function load(next) {
			var query = input.value.trim();
			var mine = ++request;
			more.hidden = true;
			if (next === 1) {
				list.textContent = '';
			}
			if (query.length < 2) {
				count.textContent = '';
				return;
			}
			count.textContent = 'Searching…';
			var url = new URL(box.dataset.api);
			url.searchParams.set('q', query);
			url.searchParams.set('tier', select.value);
			url.searchParams.set('page', next);
			fetch(url)
				.then(function (response) {
					if (!response.ok) {
						throw new Error('HTTP ' + response.status);
					}
					return response.json();
				})
				.then(function (result) {
					if (mine !== request) {
						return;
					}
					page = next;
					count.textContent = result.total ? plural(result.total, 'item') + ' in ' + plural(result.packs, 'pack') : 'Nothing found.';
					result.items.forEach(show);
					more.hidden = page >= result.pages;
				})
				.catch(function () {
					if (mine === request) {
						count.textContent = 'The search didn\'t work. Please try again.';
						more.hidden = next === 1;
					}
				});
		}

		function remember() {
			var url = new URL(window.location);
			url.searchParams.delete('prop');
			url.searchParams.delete('type');
			if (input.value.trim()) {
				url.searchParams.set('prop', input.value.trim());
				if (select.value !== 'prop') {
					url.searchParams.set('type', select.value);
				}
			}
			window.history.replaceState(null, '', url);
		}

		function changed() {
			remember();
			load(1);
		}

		input.addEventListener('input', function () {
			clearTimeout(timer);
			timer = setTimeout(changed, 250);
		});
		select.addEventListener('change', changed);
		more.addEventListener('click', function () { load(page + 1); });

		controls.appendChild(input);
		controls.appendChild(select);
		box.textContent = '';
		[controls, count, list, more].forEach(function (node) { box.appendChild(node); });

		var params = new URLSearchParams(window.location.search);
		var type = params.get('type');
		if (TYPES.some(function (known) { return known[0] === type; })) {
			select.value = type;
		}
		input.value = params.get('prop') || '';
		load(1);
	});
})();
