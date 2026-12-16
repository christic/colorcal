(function () {
	var app = document.querySelector('.colorcal-app');
	if (!app || app.getAttribute('data-colorcal-ready') === '1') {
		return;
	}
	app.setAttribute('data-colorcal-ready', '1');

	var forms = document.querySelectorAll('form');
	for (var f = 0; f < forms.length; f++) {
		if (!forms[f].querySelector('input[name="token"]') && typeof token !== 'undefined') {
			var hidden = document.createElement('input');
			hidden.type = 'hidden';
			hidden.name = 'token';
			hidden.value = token;
			forms[f].appendChild(hidden);
		}
	}

	var pop = document.getElementById('colorcal-pop');
	var popTitle = document.getElementById('colorcal-pop-title');
	var popDate = document.getElementById('colorcal-pop-date');
	var allday = document.getElementById('event-allday');
	var yearly = document.getElementById('event-yearly');
	var custom = document.getElementById('event-custom');
	var customBox = document.getElementById('colorcal-custom');
	var endWrap = document.getElementById('colorcal-end');
	var startLabel = document.getElementById('event-start-label');
	var kindSelect = document.getElementById('event-kind');
	var nthRow = document.getElementById('colorcal-nth-row');
	var nthSelect = document.getElementById('event-nth');
	var weekdaySelect = document.getElementById('event-weekday');
	var monthSelect = document.getElementById('event-month');
	var times = document.getElementById('colorcal-times');
	var startDate = document.getElementById('event-start');
	var endDate = document.getElementById('event-end');
	var startTime = document.getElementById('event-start-time');
	var endTime = document.getElementById('event-end-time');
	var eventId = document.getElementById('event-id');
	var deleteId = document.getElementById('event-delete-id');
	var deleteForm = document.getElementById('colorcal-delete-form');
	var label = document.getElementById('event-label');
	var title = document.getElementById('event-title');
	var save = document.getElementById('colorcal-save');
	var months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

	function clickHitsBox(target, box) {
		var node = target;
		while (node) {
			if (node === box) {
				return true;
			}
			if (node.tagName === 'LABEL' && node.contains && box && node.contains(box)) {
				return true;
			}
			node = node.parentNode;
		}
		return false;
	}
	function shieldTimeClick(input) {
		if (!input) {
			return;
		}
		input.addEventListener('blur', function () {
			var block = function (e) {
				if (clickHitsBox(e.target, allday) || clickHitsBox(e.target, yearly)) {
					e.preventDefault();
					e.stopPropagation();
				}
				document.removeEventListener('click', block, true);
			};
			document.addEventListener('click', block, true);
			setTimeout(function () {
				document.removeEventListener('click', block, true);
			}, 400);
		});
	}
	shieldTimeClick(startTime);
	shieldTimeClick(endTime);

	function syncAllDay() {
		if (!allday || !times) {
			return;
		}
		times.hidden = allday.checked;
	}

	function customKind() {
		return kindSelect ? kindSelect.value : 'nth';
	}

	function syncCustom() {
		var on = custom && custom.checked;
		var weekdayRule = !on || customKind() === 'nth';
		if (customBox) {
			customBox.hidden = !on;
		}
		if (nthRow) {
			nthRow.hidden = !on || customKind() !== 'nth';
		}
		if (endWrap) {
			endWrap.hidden = on;
		}
		if (endDate) {
			endDate.required = !on;
			if (on && startDate) {
				endDate.value = startDate.value;
			}
		}
		if (startLabel) {
			startLabel.textContent = on && weekdayRule ? 'Year' : 'Starts';
		}
		var startWrap = document.getElementById('colorcal-start');
		var hideYear = on && customKind() !== 'nth';
		if (startWrap) {
			startWrap.hidden = hideYear;
		}
		if (startDate) {
			startDate.required = !hideYear;
		}
	}

	function applyDateToCustom(iso) {
		var parts = (iso || '').split('-');
		if (parts.length !== 3) {
			return;
		}
		var year = parseInt(parts[0], 10);
		var month = parseInt(parts[1], 10);
		var day = parseInt(parts[2], 10);
		var date = new Date(year, month - 1, day);
		if (isNaN(date.getTime())) {
			return;
		}
		var nth = Math.floor((day - 1) / 7) + 1;
		if (nthSelect) {
			nthSelect.value = String(nth);
		}
		if (weekdaySelect) {
			weekdaySelect.value = String(date.getDay());
		}
		if (monthSelect) {
			monthSelect.value = String(month);
		}
	}

	function pretty(iso) {
		var parts = (iso || '').split('-');
		if (parts.length !== 3) {
			return '';
		}
		var month = months[parseInt(parts[1], 10) - 1] || '';
		return month + ' ' + parseInt(parts[2], 10) + ', ' + parts[0];
	}

	function openPop() {
		if (!pop) {
			return;
		}
		pop.className = pop.className.replace(' is-open', '') + ' is-open';
	}

	function closePop() {
		if (!pop) {
			return;
		}
		pop.className = pop.className.replace(' is-open', '');
	}

	function setMode(editing) {
		if (popTitle) {
			popTitle.textContent = editing ? 'Edit a day' : 'Add a day';
		}
		if (save) {
			save.textContent = editing ? 'Save day' : 'Add day';
		}
		if (deleteForm) {
			deleteForm.hidden = !editing;
		}
	}

	function showDayMsg(text) {
		var msg = document.getElementById('colorcal-daymsg');
		if (!msg) {
			return;
		}
		msg.textContent = text;
		msg.hidden = false;
	}

	function hideDayMsg() {
		var msg = document.getElementById('colorcal-daymsg');
		if (msg) {
			msg.hidden = true;
		}
	}

	function clockMinutes(value) {
		var parts = (value || '00:00').split(':');
		return (parseInt(parts[0], 10) || 0) * 60 + (parseInt(parts[1], 10) || 0);
	}

	function fromMinutes(mins) {
		var h = Math.floor(mins / 60);
		var m = mins % 60;
		return (h < 10 ? '0' : '') + h + ':' + (m < 10 ? '0' : '') + m;
	}

	function prettyClock(value) {
		var parts = (value || '00:00').split(':');
		var h = parseInt(parts[0], 10) || 0;
		var ap = h >= 12 ? 'PM' : 'AM';
		var h12 = h % 12;
		if (h12 === 0) {
			h12 = 12;
		}
		return h12 + ':' + parts[1] + ' ' + ap;
	}

	function rangesOnDay(chip, date) {
		var start = chip.getAttribute('data-start') || '';
		var end = chip.getAttribute('data-end') || '';
		var yearly = chip.getAttribute('data-yearly') === '1';
		var rule = chip.getAttribute('data-rule') || 'date';
		if (yearly && (rule === 'nth' || rule === 'easter' || rule === 'goodfriday')) {
			start = date;
			end = date;
		} else if (yearly && start.length >= 10 && end.length >= 10) {
			var y = parseInt(date.slice(0, 4), 10);
			var sm = start.slice(5);
			var em = end.slice(5);
			start = date.slice(0, 4) + '-' + sm;
			end = date.slice(0, 4) + '-' + em;
			if (end < start) {
				if (date.slice(5) <= em) {
					start = (y - 1) + '-' + sm;
				} else {
					end = (y + 1) + '-' + em;
				}
			}
		}
		if (date < start || date > end) {
			return [];
		}
		if (chip.getAttribute('data-allday') === '1') {
			return [[0, 1440]];
		}
		var from = date === start ? clockMinutes(chip.getAttribute('data-start-time')) : 0;
		var to = date === end ? clockMinutes(chip.getAttribute('data-end-time')) : 1440;
		if (to === 1439) {
			to = 1440;
		}
		if (to <= from) {
			return [[0, 1440]];
		}
		return [[from, to]];
	}

	function freeSlot(ranges) {
		var used = ranges.slice().sort(function (a, b) {
			return a[0] - b[0];
		});
		var merged = [];
		var i;
		for (i = 0; i < used.length; i++) {
			if (!merged.length || used[i][0] > merged[merged.length - 1][1]) {
				merged.push([used[i][0], used[i][1]]);
			} else if (used[i][1] > merged[merged.length - 1][1]) {
				merged[merged.length - 1][1] = used[i][1];
			}
		}
		var gaps = [];
		var cursor = 0;
		for (i = 0; i < merged.length; i++) {
			if (merged[i][0] > cursor) {
				gaps.push([cursor, merged[i][0]]);
			}
			if (merged[i][1] > cursor) {
				cursor = merged[i][1];
			}
		}
		if (cursor < 1440) {
			gaps.push([cursor, 1440]);
		}
		var pick = null;
		for (i = 0; i < gaps.length; i++) {
			var startMin = gaps[i][0];
			var endMin = gaps[i][1] >= 1440 ? 1439 : gaps[i][1];
			if (endMin <= startMin) {
				continue;
			}
			if (startMin > 0) {
				return [startMin, endMin];
			}
			if (!pick) {
				pick = [startMin, endMin];
			}
		}
		return pick;
	}

	function openAdd(date, dayEl) {
		var chips = dayEl ? dayEl.querySelectorAll('.colorcal-chip') : [];
		if (chips.length >= 2) {
			showDayMsg('A day can only have two colors.');
			return;
		}
		var ranges = [];
		var c;
		for (c = 0; c < chips.length; c++) {
			var part = rangesOnDay(chips[c], date);
			var p;
			for (p = 0; p < part.length; p++) {
				ranges.push(part[p]);
			}
		}
		var slot = null;
		var usedText = '';
		if (chips.length === 1) {
			if (ranges.length && ranges[0][0] === 0 && ranges[0][1] >= 1440) {
				usedText = 'All day';
			} else if (ranges.length) {
				usedText = prettyClock(fromMinutes(ranges[0][0])) + ' – ' + prettyClock(fromMinutes(ranges[0][1] >= 1440 ? 1439 : ranges[0][1]));
			}
			slot = freeSlot(ranges);
			if (!slot) {
				showDayMsg('That day is already covered. Change the first color before adding another.');
				return;
			}
		}
		hideDayMsg();
		if (eventId) {
			eventId.value = '';
		}
		if (title) {
			title.value = '';
		}
		if (startDate) {
			startDate.value = date;
		}
		if (endDate) {
			endDate.value = date;
		}
		if (slot) {
			if (allday) {
				allday.checked = false;
			}
			if (startTime) {
				startTime.value = fromMinutes(slot[0]);
			}
			if (endTime) {
				endTime.value = fromMinutes(slot[1]);
			}
		} else {
			if (allday) {
				allday.checked = true;
			}
			if (startTime) {
				startTime.value = '00:00';
			}
			if (endTime) {
				endTime.value = '23:59';
			}
		}
		if (yearly) {
			yearly.checked = true;
		}
		if (custom) {
			custom.checked = false;
		}
		if (kindSelect) {
			kindSelect.value = 'nth';
		}
		applyDateToCustom(date);
		if (label && label.options.length) {
			label.selectedIndex = 0;
		}
		syncAllDay();
		syncCustom();
		setMode(false);
		if (popDate) {
			popDate.textContent = usedText ? pretty(date) + '. ' + usedText + ' is already used.' : pretty(date);
		}
		openPop();
	}

	function openEdit(el) {
		var id = el.getAttribute('data-id') || '';
		if (eventId) {
			eventId.value = id;
		}
		if (deleteId) {
			deleteId.value = id;
		}
		if (label) {
			label.value = el.getAttribute('data-label') || '';
		}
		if (title) {
			title.value = el.getAttribute('data-title') || '';
		}
		if (startDate) {
			startDate.value = el.getAttribute('data-start') || '';
		}
		if (endDate) {
			endDate.value = el.getAttribute('data-end') || '';
		}
		if (startTime) {
			startTime.value = el.getAttribute('data-start-time') || '00:00';
		}
		if (endTime) {
			endTime.value = el.getAttribute('data-end-time') || '23:59';
		}
		if (allday) {
			allday.checked = el.getAttribute('data-allday') === '1';
		}
		if (yearly) {
			yearly.checked = el.getAttribute('data-yearly') === '1';
		}
		if (custom) {
			var rule = el.getAttribute('data-rule') || 'date';
			custom.checked = rule === 'nth' || rule === 'easter' || rule === 'goodfriday';
			if (kindSelect) {
				kindSelect.value = (rule === 'easter' || rule === 'goodfriday') ? rule : 'nth';
			}
		}
		if (nthSelect && el.getAttribute('data-nth')) {
			nthSelect.value = el.getAttribute('data-nth');
		}
		if (weekdaySelect && el.getAttribute('data-weekday') !== null) {
			weekdaySelect.value = el.getAttribute('data-weekday');
		}
		if (monthSelect && el.getAttribute('data-month')) {
			monthSelect.value = el.getAttribute('data-month');
		}
		syncAllDay();
		syncCustom();
		setMode(true);
		if (popDate) {
			popDate.textContent = pretty(startDate ? startDate.value : '');
		}
		openPop();
	}

	if (allday) {
		allday.addEventListener('change', syncAllDay);
		syncAllDay();
	}
	if (custom) {
		custom.addEventListener('change', function () {
			if (custom.checked && startDate) {
				applyDateToCustom(startDate.value);
			}
			syncCustom();
		});
		syncCustom();
	}
	if (kindSelect) {
		kindSelect.addEventListener('change', syncCustom);
	}
	var savingDay = false;
	function deleteButtons(disabled) {
		var actions = document.querySelectorAll('input[name="action"][value="delete-event"]');
		var i;
		for (i = 0; i < actions.length; i++) {
			var form = actions[i].form;
			var button = form ? form.querySelector('button') : null;
			if (button) {
				button.disabled = disabled;
			}
		}
	}
	function showSaving(title) {
		var saving = document.getElementById('colorcal-saving');
		var heading = document.getElementById('colorcal-saving-title');
		if (heading) {
			heading.textContent = title || 'Saving the day';
		}
		if (saving && saving.className.indexOf('is-open') === -1) {
			saving.className += ' is-open';
		}
		if (save) {
			save.disabled = true;
		}
		deleteButtons(true);
	}
	function hideSaving() {
		var saving = document.getElementById('colorcal-saving');
		var heading = document.getElementById('colorcal-saving-title');
		if (heading) {
			heading.textContent = 'Saving the day';
		}
		if (saving) {
			saving.className = saving.className.replace(' is-open', '');
		}
		if (save) {
			save.disabled = false;
		}
		deleteButtons(false);
		savingDay = false;
	}
	var eventForm = document.getElementById('colorcal-event-form');
	if (eventForm) {
		eventForm.addEventListener('submit', function (e) {
			if (custom && custom.checked && startDate && endDate) {
				endDate.value = startDate.value;
				endDate.required = false;
			}
			if (savingDay) {
				e.preventDefault();
				return;
			}
			savingDay = true;
			showSaving('Saving the day');
		});
	}
	var deleteActions = document.querySelectorAll('input[name="action"][value="delete-event"]');
	var deleteIndex;
	for (deleteIndex = 0; deleteIndex < deleteActions.length; deleteIndex++) {
		(function (form) {
			if (!form || form.getAttribute('data-colorcal-bound') === '1') {
				return;
			}
			form.setAttribute('data-colorcal-bound', '1');
			form.addEventListener('submit', function (e) {
				if (form.getAttribute('data-colorcal-go') === '1') {
					return;
				}
				e.preventDefault();
				if (!window.confirm('Remove this from the calendar?')) {
					return;
				}
				form.setAttribute('data-colorcal-go', '1');
				savingDay = true;
				showSaving('Removing the day');
				form.submit();
			});
		})(deleteActions[deleteIndex].form);
	}
	window.addEventListener('pageshow', hideSaving);

	var swatches = document.querySelectorAll('.colorcal-swatch');
	var colorInput = document.getElementById('label-color');
	for (var i = 0; i < swatches.length; i++) {
		swatches[i].addEventListener('click', function () {
			if (colorInput) {
				colorInput.value = this.getAttribute('data-color');
			}
		});
	}

	var days = document.querySelectorAll('.colorcal-day');
	for (var d = 0; d < days.length; d++) {
		days[d].addEventListener('click', function () {
			if (this.parentNode && this.parentNode.className.indexOf('colorcal-grid-locked') !== -1) {
				return;
			}
			var date = this.getAttribute('data-date');
			if (!date) {
				return;
			}
			openAdd(date, this);
		});
	}

	var edits = document.querySelectorAll('.colorcal-edit');
	for (var c = 0; c < edits.length; c++) {
		edits[c].addEventListener('click', function (e) {
			e.stopPropagation();
			openEdit(this);
		});
	}

	var closers = [document.getElementById('colorcal-pop-close'), document.getElementById('colorcal-pop-cancel')];
	for (var k = 0; k < closers.length; k++) {
		if (closers[k]) {
			closers[k].addEventListener('click', closePop);
		}
	}
	if (pop) {
		pop.addEventListener('click', function (e) {
			if (e.target === pop) {
				closePop();
			}
		});
	}
	var namePop = document.getElementById('colorcal-name-pop');
	var nameOpen = document.getElementById('colorcal-name-open');
	var nameInput = document.getElementById('rename-area');
	function openName() {
		if (!namePop) {
			return;
		}
		namePop.className = namePop.className.replace(' is-open', '') + ' is-open';
		if (nameInput) {
			nameInput.focus();
			nameInput.select();
		}
	}
	function closeName() {
		if (!namePop) {
			return;
		}
		namePop.className = namePop.className.replace(' is-open', '');
	}
	if (nameOpen) {
		nameOpen.addEventListener('click', openName);
	}
	var nameClosers = [document.getElementById('colorcal-name-close'), document.getElementById('colorcal-name-cancel')];
	for (var n = 0; n < nameClosers.length; n++) {
		if (nameClosers[n]) {
			nameClosers[n].addEventListener('click', closeName);
		}
	}
	if (namePop) {
		namePop.addEventListener('click', function (e) {
			if (e.target === namePop) {
				closeName();
			}
		});
	}

	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' || e.keyCode === 27) {
			if (namePop && namePop.className.indexOf('is-open') !== -1) {
				closeName();
				return;
			}
			closePop();
		}
	});

	var jumpMonth = document.getElementById('colorcal-jump-month');
	var jumpYear = document.getElementById('colorcal-jump-year');
	var monthBar = document.getElementById('colorcal-monthbar');
	function goMonth() {
		if (!jumpMonth || !jumpYear || !monthBar) {
			return;
		}
		var area = monthBar.getAttribute('data-area') || '';
		var chosen = jumpYear.value + '-' + jumpMonth.value;
		window.location = 'config.php?display=colorcal&area=' + encodeURIComponent(area) + '&month=' + encodeURIComponent(chosen) + '#colorcal-calendar';
	}
	if (jumpMonth) {
		jumpMonth.addEventListener('change', goMonth);
	}
	if (jumpYear) {
		jumpYear.addEventListener('change', goMonth);
	}

	function land() {
		var ids = { cal: 'colorcal-calendar', colors: 'colorcal-colors', 'default': 'colorcal-default', name: 'colorcal-name', zone: 'colorcal-zone' };
		var hash = window.location.hash ? window.location.hash.replace('#', '') : '';
		var el = hash ? document.getElementById(hash) : null;
		if (!el) {
			var match = window.location.search.match(/[?&]focus=([a-z]+)/);
			if (match && ids[match[1]]) {
				el = document.getElementById(ids[match[1]]);
			}
		}
		if (el && el.scrollIntoView) {
			el.scrollIntoView(true);
		}
	}
	var copyForm = document.getElementById('colorcal-copy-form');
	if (copyForm) {
		copyForm.addEventListener('submit', function (e) {
			var from = document.getElementById('copy-from');
			var onto = document.getElementById('copy-onto');
			if (!from || !onto || from.value === onto.value) {
				e.preventDefault();
				window.alert('Pick two different areas.');
				return;
			}
			var fromName = from.options[from.selectedIndex].text;
			var ontoName = onto.options[onto.selectedIndex].text;
			if (!window.confirm('Replace the colors and days on ' + ontoName + ' with a copy of ' + fromName + '? The time zone stays as it is.')) {
				e.preventDefault();
			}
		});
	}
	var refresh = document.getElementById('colorcal-refresh');
	if (refresh) {
		refresh.addEventListener('click', function (e) {
			e.preventDefault();
			var url = refresh.getAttribute('href') || '';
			var target = url + (url.indexOf('?') === -1 ? '?' : '&') + 'now=' + String(new Date().getTime());
			if (window.location.hash) {
				target += '#';
			}
			window.location = target;
		});
	}
	land();
	window.addEventListener('load', function () {
		land();
		setTimeout(land, 60);
	});
})();
