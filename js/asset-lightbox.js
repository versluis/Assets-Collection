/*
 * Contact-sheet lightbox for single Asset posts.
 * Thumbnails link to the full image, so without JS they still work;
 * with JS they open in a native <dialog> (Esc, click outside or the button closes it).
 * The left and right cursor keys, or a swipe, step through the sheets.
 */
(function () {
	var links = Array.from(document.querySelectorAll('.asset-catalog__sheet'));
	if (!links.length || typeof HTMLDialogElement !== 'function') {
		return;
	}

	var dialog = document.createElement('dialog');
	dialog.className = 'asset-lightbox';
	dialog.innerHTML = '<button type="button" class="asset-lightbox__close" aria-label="Close">&times;</button><img alt="">';
	document.body.appendChild(dialog);

	var img = dialog.querySelector('img');
	var current = 0;
	var touchX = null;

	// show one sheet, going round at both ends, and fetch its neighbours so stepping feels instant
	function show(index) {
		current = (index + links.length) % links.length;
		var thumb = links[current].querySelector('img');
		img.src = links[current].href;
		img.alt = (thumb && thumb.alt) || 'Contact sheet ' + (current + 1) + ' of ' + links.length;
		[current + 1, current - 1 + links.length].forEach(function (next) {
			new Image().src = links[next % links.length].href;
		});
	}

	links.forEach(function (link, index) {
		link.addEventListener('click', function (event) {
			event.preventDefault();
			show(index);
			dialog.showModal();
		});
	});

	dialog.addEventListener('keydown', function (event) {
		if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
			return; // leave browser shortcuts such as Cmd+Left alone
		}
		if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
			event.preventDefault();
			show(current + (event.key === 'ArrowRight' ? 1 : -1));
		}
	});

	// swipe with one finger; a pinch to zoom doesn't count
	dialog.addEventListener('touchstart', function (event) {
		touchX = event.touches.length === 1 ? event.touches[0].clientX : null;
	}, { passive: true });
	dialog.addEventListener('touchend', function (event) {
		var zoomed = window.visualViewport && window.visualViewport.scale > 1.01;
		if (touchX !== null && !zoomed && !event.touches.length) {
			var moved = event.changedTouches[0].clientX - touchX;
			if (Math.abs(moved) > 60) {
				show(current + (moved < 0 ? 1 : -1));
			}
		}
		touchX = null;
	});

	dialog.querySelector('.asset-lightbox__close').addEventListener('click', function () {
		dialog.close();
	});

	// a click on the backdrop lands on the dialog itself, not its contents
	dialog.addEventListener('click', function (event) {
		if (event.target === dialog) {
			dialog.close();
		}
	});

	dialog.addEventListener('close', function () {
		img.removeAttribute('src');
	});
})();
