/*
 * YooperGEDView: the button for reporting a problem (includes/problem_report.php).
 *
 * Opens and closes the box, keeps what was typed until it has been sent (closing the box, or going to
 * another page in the same window, loses nothing), and sends the report with the address of the page.
 */
(function () {
	'use strict';

	var root = document.getElementById('problem_report');
	if (!root || !window.fetch || !window.FormData) {
		return;
	}
	var opener = document.getElementById('problem_report_open');
	var box = document.getElementById('problem_report_box');
	var closer = document.getElementById('problem_report_close');
	var form = document.getElementById('problem_report_form');
	var text = document.getElementById('problem_report_text');
	var status = document.getElementById('problem_report_status');
	var send = document.getElementById('problem_report_send');
	var sendLabel = send.textContent;
	var draftKey = 'problem_report_draft';

	// What was typed and not yet sent.  A browser that keeps nothing for a page still sends reports.
	function draft() {
		try {
			return window.sessionStorage.getItem(draftKey) || '';
		} catch (e) {
			return '';
		}
	}
	function keepDraft(words) {
		try {
			if (words) {
				window.sessionStorage.setItem(draftKey, words);
			} else {
				window.sessionStorage.removeItem(draftKey);
			}
		} catch (e) {
			// Nothing to do: the words are still in the box.
		}
	}
	function say(words, kind) {
		status.textContent = words;
		status.className = 'problem_report_status' + (kind ? ' problem_report_' + kind : '');
	}
	function open() {
		box.style.display = '';
		opener.style.display = 'none';
		opener.setAttribute('aria-expanded', 'true');
		text.focus();
	}
	function close() {
		box.style.display = 'none';
		opener.style.display = '';
		opener.setAttribute('aria-expanded', 'false');
		if (status.className.indexOf('problem_report_good') !== -1) {
			say('', '');
		}
		opener.focus();
	}
	function failed() {
		say(root.getAttribute('data-failed'), 'bad');
	}

	text.value = draft();
	opener.addEventListener('click', open);
	closer.addEventListener('click', close);
	root.addEventListener('keydown', function (event) {
		if (event.key === 'Escape' && box.style.display !== 'none') {
			close();
		}
	});
	text.addEventListener('input', function () {
		keepDraft(text.value);
		say('', '');
	});
	form.addEventListener('submit', function (event) {
		event.preventDefault();
		if (send.disabled) {
			return;
		}
		if (text.value.replace(/\s+/g, '') === '') {
			say(root.getAttribute('data-empty'), 'bad');
			text.focus();
			return;
		}
		form.elements.page.value = window.location.href;
		send.disabled = true;
		send.textContent = root.getAttribute('data-sending');
		say('', '');
		window.fetch(form.action, {method: 'POST', body: new window.FormData(form), credentials: 'same-origin'}).then(function (answer) {
			return answer.text().then(function (words) {
				// "sent" is the page's own word: a sign-in page that came back instead is not a report taken.
				if (answer.status === 200 && words === 'sent') {
					text.value = '';
					keepDraft('');
					say(root.getAttribute('data-thanks'), 'good');
				} else if (answer.status === 400 && words !== '' && words.length < 300) {
					say(words, 'bad');
				} else {
					failed();
				}
			});
		}).catch(failed).then(function () {
			send.disabled = false;
			send.textContent = sendLabel;
		});
	});

	root.style.display = '';
}());
