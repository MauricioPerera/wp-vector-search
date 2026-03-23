(function () {
	'use strict';

	document.querySelectorAll('.wpvs-search-widget').forEach(function (widget) {
		var input      = widget.querySelector('.wpvs-search-input');
		var resultsDiv = widget.querySelector('.wpvs-search-results');
		var form       = widget.querySelector('.wpvs-search-form');
		var endpoint   = widget.dataset.endpoint || wpvsConfig.endpoint;
		var limit      = parseInt(widget.dataset.limit, 10) || 10;
		var debounce   = null;

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			doSearch();
		});

		input.addEventListener('input', function () {
			clearTimeout(debounce);
			debounce = setTimeout(doSearch, 300);
		});

		function doSearch() {
			var query = input.value.trim();
			if (query.length < 2) {
				resultsDiv.innerHTML = '';
				return;
			}

			var url = endpoint + '?text=' + encodeURIComponent(query) + '&limit=' + limit;
			var headers = {};
			if (typeof wpvsConfig !== 'undefined' && wpvsConfig.nonce) {
				headers['X-WP-Nonce'] = wpvsConfig.nonce;
			}

			fetch(url, { headers: headers })
				.then(function (r) { return r.json(); })
				.then(function (data) {
					renderResults(data.results || []);
				})
				.catch(function () {
					resultsDiv.innerHTML = '<p class="wpvs-error">Search failed.</p>';
				});
		}

		function renderResults(results) {
			if (!results.length) {
				resultsDiv.innerHTML = '<p class="wpvs-no-results">No results found.</p>';
				return;
			}

			var html = '<ul class="wpvs-results-list">';
			results.forEach(function (r) {
				html += '<li class="wpvs-result-item">';
				html += '<a href="' + escHtml(r.url) + '" class="wpvs-result-link">';
				html += '<strong class="wpvs-result-title">' + escHtml(r.title) + '</strong>';
				html += '</a>';
				if (r.excerpt) {
					html += '<p class="wpvs-result-excerpt">' + escHtml(r.excerpt) + '</p>';
				}
				html += '<span class="wpvs-result-meta">' + escHtml(r.post_type) + ' &middot; Score: ' + r.score + '</span>';
				html += '</li>';
			});
			html += '</ul>';

			resultsDiv.innerHTML = html;
		}

		function escHtml(str) {
			var div = document.createElement('div');
			div.appendChild(document.createTextNode(str || ''));
			return div.innerHTML;
		}
	});
})();
