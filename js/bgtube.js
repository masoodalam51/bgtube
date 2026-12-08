/**
 * BGTube front end. One delegated listener, no per-embed setup, so it also
 * works for content added after page load (AJAX, infinite scroll, builders).
 */
(function () {
	'use strict';

	var VIDEO_ID = /^[a-zA-Z0-9_-]{11}$/;
	var HOST_PRIVATE = 'https://www.youtube-nocookie.com';
	var HOST_STANDARD = 'https://www.youtube.com';
	var warmed = {};

	function hostFor(player) {
		// Anything other than an explicit "0" keeps privacy-enhanced mode.
		return player.getAttribute('data-nocookie') === '0' ? HOST_STANDARD : HOST_PRIVATE;
	}

	function loadPlayer(player) {
		if (player.getAttribute('data-bgtube-loaded') === '1') {
			return;
		}

		var id = player.getAttribute('data-video-id') || '';
		if (!VIDEO_ID.test(id)) {
			return;
		}

		var params = new URLSearchParams({ autoplay: '1', playsinline: '1' });
		if (player.getAttribute('data-limit-related') !== '0') {
			params.set('rel', '0');
		}

		var start = parseInt(player.getAttribute('data-start'), 10);
		if (start > 0) {
			params.set('start', String(start));
		}

		if (/^https?:$/.test(window.location.protocol)) {
			params.set('origin', window.location.origin);
		}

		var iframe = document.createElement('iframe');
		iframe.className = 'bgtube-iframe';
		iframe.src = hostFor(player) + '/embed/' + encodeURIComponent(id) + '?' + params.toString();
		iframe.title = player.getAttribute('data-video-title') || 'YouTube video';
		iframe.setAttribute('allow', 'accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; web-share');
		iframe.setAttribute('allowfullscreen', '');

		/*
		 * YouTube Error 153 appears when the embed request carries no Referer.
		 * Send the site origin explicitly. A site-wide "Referrer-Policy: no-referrer"
		 * header overrides this and must be relaxed.
		 */
		iframe.referrerPolicy = 'strict-origin-when-cross-origin';

		player.setAttribute('data-bgtube-loaded', '1');
		player.replaceChildren(iframe);
		iframe.focus();
	}

	// Open the connection to YouTube just before the visitor is likely to click.
	function warm(event) {
		var target = event.target;
		var trigger = target && target.closest ? target.closest('.bgtube-trigger') : null;
		var player = trigger ? trigger.closest('.bgtube-player') : null;
		if (!player) {
			return;
		}

		var host = hostFor(player);
		if (warmed[host]) {
			return;
		}

		warmed[host] = true;
		var link = document.createElement('link');
		link.rel = 'preconnect';
		link.href = host;
		document.head.appendChild(link);
	}

	document.addEventListener('click', function (event) {
		if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
			return;
		}

		var target = event.target;
		var trigger = target && target.closest ? target.closest('.bgtube-trigger') : null;
		var player = trigger ? trigger.closest('.bgtube-player') : null;
		if (!player) {
			return;
		}

		event.preventDefault();
		loadPlayer(player);
	});

	// Links activate on Enter by default. Add Space so it behaves like a button.
	document.addEventListener('keydown', function (event) {
		if (event.key !== ' ' && event.key !== 'Spacebar') {
			return;
		}

		var target = event.target;
		var trigger = target && target.closest ? target.closest('.bgtube-trigger') : null;
		if (trigger) {
			event.preventDefault();
			trigger.click();
		}
	});

	document.addEventListener('pointerover', warm, { passive: true });
	document.addEventListener('focusin', warm);
})();
