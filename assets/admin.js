(function () {
	'use strict';

	var previewRequestId = 0;

	function refreshPreview(form) {
		var actionUrl = form.getAttribute('action');
		var previewAction = form.getAttribute('data-preview-action');
		var target = document.getElementById('indexsentry-support-report');
		var hostPreview = document.querySelector('[data-indexsentry-host-preview]');
		var creditPreview = document.querySelector('[data-indexsentry-credit-preview]');
		var status = form.querySelector('.indexsentry-copy-status');
		if (!actionUrl || !previewAction || !target || !window.fetch || !window.FormData) {
			return;
		}

		var requestId = ++previewRequestId;
		var body = new FormData(form);
		body.set('action', previewAction);

		fetch(actionUrl, {
			method: 'POST',
			body: body,
			credentials: 'same-origin'
		})
			.then(function (response) {
				if (!response.ok) {
					throw new Error('Preview request failed');
				}
				return response.json();
			})
			.then(function (payload) {
				if (requestId !== previewRequestId || !payload || !payload.success || !payload.data) {
					return;
				}

				if (typeof payload.data.text === 'string') {
					target.value = payload.data.text;
				}

				if (hostPreview) {
					var siteHost = payload.data.site_host || '';
					var hostPrefix = form.getAttribute('data-host-prefix') || 'Site hostname:';
					hostPreview.textContent = siteHost ? hostPrefix + ' ' + siteHost : '';
					hostPreview.hidden = !siteHost;
				}

				if (creditPreview) {
					var creditText = payload.data.credit_text || '';
					creditPreview.textContent = creditText;
					creditPreview.hidden = !creditText;
				}

				if (status && status.classList.contains('indexsentry-copy-status--error')) {
					status.textContent = '';
					status.classList.remove('indexsentry-copy-status--error');
				}
			})
			.catch(function () {
				if (requestId !== previewRequestId || !status) {
					return;
				}
				status.textContent = form.getAttribute('data-preview-error') || 'Could not refresh preview.';
				status.classList.add('indexsentry-copy-status--error');
			});
	}

	document.addEventListener('change', function (event) {
		var toggle = event.target.closest('[data-indexsentry-optin]');
		if (!toggle || !toggle.form) {
			return;
		}

		refreshPreview(toggle.form);
	});

	document.addEventListener('click', function (event) {
		var button = event.target.closest('[data-indexsentry-copy]');
		if (!button) {
			return;
		}

		var selector = button.getAttribute('data-indexsentry-copy');
		var target = selector ? document.querySelector(selector) : null;
		var status = document.querySelector('.indexsentry-copy-status');
		if (!target) {
			return;
		}

		var text = target.value || target.textContent || '';
		var copiedLabel = button.getAttribute('data-copied-label') || 'Copied.';
		var failedLabel = button.getAttribute('data-copy-failed-label') || 'Copy failed.';

		var done = function (ok) {
			if (status) {
				status.textContent = ok ? copiedLabel : failedLabel;
				status.classList.toggle('indexsentry-copy-status--error', !ok);
			}
		};

		if (window.isSecureContext && navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(
				function () {
					done(true);
				},
				function () {
					target.focus();
					target.select();
					done(document.execCommand('copy'));
				}
			);
			return;
		}

		target.focus();
		target.select();
		done(document.execCommand('copy'));
	});
}());
