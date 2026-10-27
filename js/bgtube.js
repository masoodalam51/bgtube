(function () {
	'use strict';

	var VIDEO_ID_PATTERN = /^[a-zA-Z0-9_-]{11}$/;

	function createElement(tagName, className) {
		var element = document.createElement(tagName);
		if (className) {
			element.className = className;
		}
		return element;
	}

	function loadPlayer(container) {
		if (!container || container.dataset.loaded === 'true') {
			return;
		}

		var videoId = container.dataset.videoId || container.dataset.id || '';
		if (!VIDEO_ID_PATTERN.test(videoId)) {
			return;
		}

		var title = container.dataset.videoTitle || 'YouTube video';
		var iframe = createElement('iframe', 'bgtube-iframe');
		var params = new URLSearchParams({
			autoplay: '1',
			rel: '0',
			playsinline: '1'
		});

		iframe.src = 'https://www.youtube-nocookie.com/embed/' +
			encodeURIComponent(videoId) + '?' + params.toString();
		iframe.title = title;
		iframe.loading = 'lazy';

		/*
		 * Error 153 can occur when YouTube receives no Referer/client identity.
		 * "origin" explicitly sends the site's origin on this cross-origin request.
		 * Do not use no-referrer for YouTube embeds.
		 */
		iframe.referrerPolicy = 'strict-origin-when-cross-origin';
		iframe.setAttribute('allow', 'accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; web-share');
		iframe.setAttribute('allowfullscreen', '');
		iframe.setAttribute('frameborder', '0');

		container.dataset.loaded = 'true';
		container.replaceChildren(iframe);
	}

	function initPlayer(container) {
		if (container.dataset.initialized === 'true') {
			return;
		}

		var videoId = container.dataset.videoId || container.dataset.id || '';
		if (!VIDEO_ID_PATTERN.test(videoId)) {
			return;
		}

		var title = container.dataset.videoTitle || 'YouTube video';
		var button = createElement('button', 'bgtube-trigger');
		button.type = 'button';
		button.setAttribute('aria-label', 'Play video: ' + title);

		var thumbnail = createElement('img', 'bgtube-thumbnail');
		thumbnail.alt = '';
		thumbnail.loading = 'lazy';
		thumbnail.decoding = 'async';
		thumbnail.dataset.videoId = videoId;
		thumbnail.dataset.thumbnailLoaded = 'false';

		thumbnail.addEventListener('error', function () {
			if (!thumbnail.dataset.fallback) {
				thumbnail.dataset.fallback = 'true';
				thumbnail.src = 'https://i.ytimg.com/vi/' + encodeURIComponent(videoId) + '/mqdefault.jpg';
			}
		});

		var playIcon = createElement('span', 'bgtube-play-icon');
		playIcon.setAttribute('aria-hidden', 'true');

		button.appendChild(thumbnail);
		button.appendChild(playIcon);
		button.addEventListener('click', function () {
			loadPlayer(container);
		});

		container.dataset.initialized = 'true';
		container.replaceChildren(button);

		// Avoid contacting YouTube's image host until this video approaches the viewport.
		if ('IntersectionObserver' in window) {
			var thumbnailObserver = new IntersectionObserver(function (entries) {
				entries.forEach(function (entry) {
					if (entry.isIntersecting && thumbnail.dataset.thumbnailLoaded !== 'true') {
						thumbnail.dataset.thumbnailLoaded = 'true';
						thumbnail.src = 'https://i.ytimg.com/vi/' +
							encodeURIComponent(videoId) + '/hqdefault.jpg';
						thumbnailObserver.unobserve(container);
					}
				});
			}, { rootMargin: '300px 0px' });

			thumbnailObserver.observe(container);
		} else {
			thumbnail.dataset.thumbnailLoaded = 'true';
			thumbnail.src = 'https://i.ytimg.com/vi/' +
				encodeURIComponent(videoId) + '/hqdefault.jpg';
		}
	}

	function init() {
		document.querySelectorAll('.bgtube-player, .youtube-player').forEach(initPlayer);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init, { once: true });
	} else {
		init();
	}
})();
