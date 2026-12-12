(function () {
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

	function openAdd(date) {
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
		if (allday) {
			allday.checked = true;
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
			popDate.textContent = pretty(date);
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
	var eventForm = document.getElementById('colorcal-event-form');
	if (eventForm) {
		eventForm.addEventListener('submit', function () {
			if (custom && custom.checked && startDate && endDate) {
				endDate.value = startDate.value;
				endDate.required = false;
			}
		});
	}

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
			var date = this.getAttribute('data-date');
			if (!date) {
				return;
			}
			openAdd(date);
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
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' || e.keyCode === 27) {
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
		window.location = 'config.php?display=colorcal&area=' + encodeURIComponent(area) + '&month=' + encodeURIComponent(chosen);
	}
	if (jumpMonth) {
		jumpMonth.addEventListener('change', goMonth);
	}
	if (jumpYear) {
		jumpYear.addEventListener('change', goMonth);
	}
})();
