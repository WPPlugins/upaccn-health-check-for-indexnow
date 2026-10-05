(function () {
	'use strict';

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
		var done = function () {
			if (status) {
				status.textContent = 'Copied.';
			}
		};

		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(done);
			return;
		}

		target.focus();
		target.select();
		document.execCommand('copy');
		done();
	});
}());
