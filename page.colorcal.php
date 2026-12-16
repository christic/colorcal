<?php
if (!defined('FREEPBX_IS_AUTH')) {
	die('No direct script access allowed');
}

$mod = \FreePBX::Colorcal();

if (!function_exists('colorcal_h')) {
	function colorcal_h($value) {
		return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
	}
	function colorcal_event_attrs($event, $mod) {
		$start = substr($event['start_at'], 0, 10);
		$end = $mod->formEndDate($event);
		$startTime = empty($event['allday']) ? substr($event['start_at'], 11, 5) : '00:00';
		$endTime = empty($event['allday']) ? substr($event['end_at'], 11, 5) : '23:59';
		return ' data-id="' . (int) $event['id'] . '"'
			. ' data-label="' . (int) $event['label_id'] . '"'
			. ' data-title="' . colorcal_h($event['title']) . '"'
			. ' data-start="' . colorcal_h($start) . '"'
			. ' data-end="' . colorcal_h($end) . '"'
			. ' data-start-time="' . colorcal_h($startTime) . '"'
			. ' data-end-time="' . colorcal_h($endTime) . '"'
			. ' data-allday="' . (!empty($event['allday']) ? '1' : '0') . '"'
			. ' data-yearly="' . (!empty($event['yearly']) ? '1' : '0') . '"'
			. ' data-rule="' . colorcal_h(isset($event['rule']) ? $event['rule'] : 'date') . '"'
			. ' data-nth="' . (int) (isset($event['nth']) ? $event['nth'] : 0) . '"'
			. ' data-weekday="' . (int) (isset($event['weekday']) ? $event['weekday'] : 0) . '"'
			. ' data-month="' . (int) substr($event['start_at'], 5, 2) . '"';
	}
	function colorcal_time_title($event) {
		if (!empty($event['allday'])) {
			return 'All day';
		}
		$start = new \DateTime($event['start_at']);
		$end = new \DateTime($event['end_at']);
		if ($start->format('Y-m-d') === $end->format('Y-m-d')) {
			return $start->format('g:i A') . ' – ' . $end->format('g:i A');
		}
		return $start->format('M j, g:i A') . ' – ' . $end->format('M j, g:i A');
	}
	function colorcal_tint($hex) {
		$hex = ltrim((string) $hex, '#');
		if (strlen($hex) !== 6 || !ctype_xdigit($hex)) {
			return 'rgba(0, 0, 0, 0.08)';
		}
		return 'rgba(' . hexdec(substr($hex, 0, 2)) . ', ' . hexdec(substr($hex, 2, 2)) . ', ' . hexdec(substr($hex, 4, 2)) . ', 0.22)';
	}
	function colorcal_remote_version() {
		$cache = sys_get_temp_dir() . '/colorcal-remote-version.txt';
		if (is_readable($cache)) {
			$age = time() - filemtime($cache);
			$cached = trim((string) @file_get_contents($cache));
			if ($cached === 'none' && $age < 3600) {
				return '';
			}
			if (preg_match('/^\d+\.\d+\.\d+$/', $cached) && $age < 43200) {
				return $cached;
			}
		}
		$body = '';
		if (function_exists('curl_init')) {
			$ch = curl_init('https://raw.githubusercontent.com/christic/colorcal/main/version.txt');
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
			curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
			curl_setopt($ch, CURLOPT_TIMEOUT, 2);
			curl_setopt($ch, CURLOPT_USERAGENT, 'ColorCalendar');
			$got = curl_exec($ch);
			$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			if (is_string($got) && $code >= 200 && $code < 300) {
				$body = $got;
			}
		}
		$line = '';
		if ($body !== '') {
			$split = preg_split("/\r\n|\n|\r/", $body, 2);
			$line = trim($split[0]);
		}
		if (!preg_match('/^\d+\.\d+\.\d+$/', $line)) {
			@file_put_contents($cache, "none\n");
			return '';
		}
		@file_put_contents($cache, $line);
		return $line;
	}
	function colorcal_notices($where, $focus, $saved, $err, $errors) {
		if ($where !== $focus) {
			return;
		}
		if ($saved !== '') {
			if ($saved === '1') {
				$text = 'Saved. Click Apply Config so the phones use it.';
			} else {
				$text = colorcal_h($saved) . ' was added. Click another day to add the next one. Click Apply Config when you are done.';
			}
			echo '<div class="colorcal-banner colorcal-banner-ok">' . $text . '</div>';
		}
		if (isset($errors[$err])) {
			echo '<div class="colorcal-banner colorcal-banner-bad">' . colorcal_h($errors[$err]) . '</div>';
		}
	}
	function colorcal_dest($mod, $dest) {
		$name = $mod->destName($dest);
		if ($name !== '') {
			return $name;
		}
		return $mod->describeDest($dest);
	}
}

$token = '';
if (isset($_SESSION['token'])) {
	$token = (string) $_SESSION['token'];
}
$tokenField = $token === '' ? '' : '<input type="hidden" name="token" value="' . colorcal_h($token) . '">';

$month = isset($_GET['month']) ? (string) $_GET['month'] : date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
	$month = date('Y-m');
}
$first = \DateTime::createFromFormat('Y-m-d', $month . '-01');
if (!$first) {
	$first = new \DateTime(date('Y-m-01'));
	$month = $first->format('Y-m');
}
$prev = clone $first;
$prev->modify('-1 month');
$next = clone $first;
$next->modify('+1 month');

$errors = array(
	'name' => 'Type a name for the color.',
	'dest' => 'Pick a destination.',
	'dates' => 'The end is before the start.',
	'overlap' => 'That overlaps another color. All day can be used once on a day. Times can share a day when they do not overlap.',
	'full' => 'A day can only have two colors.',
	'label' => 'Add a color before you add a day.',
	'area' => 'Type a name for the area.',
	'copy' => 'Pick two different areas.',
	'empty' => 'That area has no colors to copy.',
);
$err = isset($_GET['err']) ? (string) $_GET['err'] : '';
if ($mod->error !== '') {
	$err = $mod->error;
}
$saved = isset($_GET['saved']) ? (string) $_GET['saved'] : '';

$areaId = 0;
if (!empty($_POST['area'])) {
	$areaId = (int) $_POST['area'];
} elseif (!empty($_GET['area'])) {
	$areaId = (int) $_GET['area'];
}
$area = $areaId ? $mod->area($areaId) : null;
if (!$area) {
	$areaId = 0;
}

$editLabel = null;
if ($area && !empty($_GET['edit_label'])) {
	$editLabel = $mod->label((int) $_GET['edit_label']);
	if (!$editLabel || (int) $editLabel['area_id'] !== $areaId) {
		$editLabel = null;
	}
}
$editEvent = null;
if ($area && !empty($_GET['edit_event'])) {
	$editEvent = $mod->event((int) $_GET['edit_event']);
	if (!$editEvent || (int) $editEvent['area_id'] !== $areaId) {
		$editEvent = null;
	}
}

$labels = $area ? $mod->labels($areaId) : array();
$events = $area ? $mod->events($areaId) : array();
$defaultDest = $area ? $area['default_dest'] : '';
$hit = $area ? $mod->matchNow($areaId) : null;
$presets = array('#c0392b', '#1e8449', '#1a5276', '#d68910', '#6c3483', '#148f77');

$labelName = $editLabel ? $editLabel['name'] : '';
$labelColor = $editLabel ? $editLabel['color'] : '#c0392b';
$labelDest = $editLabel ? $editLabel['dest'] : '';
$labelId = $editLabel ? (int) $editLabel['id'] : 0;

$eventLabelId = $editEvent ? (int) $editEvent['label_id'] : 0;
$eventTitle = $editEvent ? $editEvent['title'] : '';
$eventStart = $editEvent ? substr($editEvent['start_at'], 0, 10) : '';
$eventEnd = $editEvent ? $mod->formEndDate($editEvent) : '';
$eventStartTime = $editEvent && empty($editEvent['allday']) ? substr($editEvent['start_at'], 11, 5) : '00:00';
$eventEndTime = $editEvent && empty($editEvent['allday']) ? substr($editEvent['end_at'], 11, 5) : '23:59';
$eventAllDay = $editEvent ? !empty($editEvent['allday']) : true;
$eventYearly = $editEvent ? !empty($editEvent['yearly']) : true;
$eventRule = $editEvent && isset($editEvent['rule']) ? $editEvent['rule'] : 'date';
$eventCustom = $eventRule === 'nth' || $eventRule === 'easter' || $eventRule === 'goodfriday';
$eventKind = ($eventRule === 'easter' || $eventRule === 'goodfriday') ? $eventRule : 'nth';
$eventNth = $editEvent && isset($editEvent['nth']) ? (int) $editEvent['nth'] : 1;
$eventWeekday = $editEvent && isset($editEvent['weekday']) ? (int) $editEvent['weekday'] : 0;
$eventMonth = $eventStart !== '' ? (int) substr($eventStart, 5, 2) : (int) date('n');
$eventId = $editEvent ? (int) $editEvent['id'] : 0;
if (!empty($mod->sticky['which']) && $mod->sticky['which'] === 'label' && !$editLabel) {
	$labelName = $mod->sticky['name'];
	$labelColor = $mod->sticky['color'];
	$labelDest = $mod->sticky['dest'];
}
if (!empty($mod->sticky['which']) && $mod->sticky['which'] === 'default') {
	$defaultDest = $mod->sticky['dest'];
}
$focus = isset($_GET['focus']) ? (string) $_GET['focus'] : '';
if (!in_array($focus, array('cal', 'colors', 'default', 'name', 'zone'), true)) {
	$focus = '';
}
if ($focus === '' && $err !== '') {
	if (in_array($err, array('dates', 'overlap', 'full', 'label'), true)) {
		$focus = 'cal';
	} elseif (!empty($mod->sticky['which']) && $mod->sticky['which'] === 'default') {
		$focus = 'default';
	} elseif ($err !== 'area') {
		$focus = 'colors';
	}
}

$gridStart = clone $first;
$gridStart->modify('-' . (int) $first->format('w') . ' days');
$areaNow = ($areaId && $area) ? $mod->now($areaId) : new \DateTime();
$today = $areaNow->format('Y-m-d');
$dows = array('Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat');
$view = (isset($_GET['view']) && $_GET['view'] === 'info') ? 'info' : 'calendar';
$calendarHref = 'config.php?display=colorcal';
if ($areaId) {
	$calendarHref .= '&amp;area=' . (int) $areaId . '&amp;month=' . colorcal_h($month);
}
?>
<div class="container-fluid colorcal-app">
	<ul class="nav nav-tabs colorcal-tabs">
		<li role="presentation"<?php echo $view === 'calendar' ? ' class="active"' : ''; ?>>
			<a href="<?php echo $calendarHref; ?>"><i class="fa fa-calendar"></i> Calendar</a>
		</li>
		<li role="presentation"<?php echo $view === 'info' ? ' class="active"' : ''; ?>>
			<a href="config.php?display=colorcal&amp;view=info"><i class="fa fa-info-circle"></i> Info</a>
		</li>
	</ul>
<?php if ($view === 'info') { ?>
	<div class="colorcal-card colorcal-info">
		<h2>Color Calendar</h2>
		<ul>
			<li>Each area has its own calendar. On the inbound route, pick that area under Color Calendar.</li>
			<li>Each area can use its own time zone. Leave it on the PBX time when every office is in the same zone. The area list shows the zone and the local time. PBX time shows the phone system's clock.</li>
			<li>Copy days copies the colors and days from one area onto another. Days already on that area are replaced. The time zone and When no color matches stay as they are.</li>
			<li>Add a color and choose where calls to that color go. The calendar stays closed until a color exists.</li>
			<li>Put the color on the days. A day can hold two colors when the times do not overlap. All day can be used once on a day.</li>
			<li>A day with no color uses When no color matches. Point that at the time condition you already use for open and closed hours. Until that is set, a call on a plain day hangs up.</li>
			<li>Click Apply Config so the phones use the change.</li>
			<li>If two colors still cover the same time, the day names the one that answers the call. Hover that line to see the destination.</li>
		</ul>
	</div>
	<div class="colorcal-card colorcal-info">
		<h2>What's new</h2>
		<ul>
			<li>Each area has a time zone. The area list shows the zone and the local time, including the PBX clock.</li>
			<li>Thanksgiving, Memorial Day, Good Friday, and Easter follow that area's clock.</li>
			<li>Copy days copies colors and days onto another area. The time zone stays.</li>
			<li>Deleting a day asks once.</li>
			<li>Refresh stays at the top.</li>
		</ul>
	</div>
	<div class="colorcal-card colorcal-info">
		<h2>Dial Plan Vizualizer</h2>
		<p>Dial Plan Vizualizer, by Adam Volchko, draws the whole call path in one picture. It is a great module for any phone system.</p>
		<p>Version <strong>1.0.35</strong> will show Color Calendar. It is not out yet. An older copy does not show Color Calendar.</p>
		<p><a href="https://github.com/madgen78/dpviz" target="_blank" rel="noopener noreferrer">github.com/madgen78/dpviz</a></p>
	</div>
<?php } elseif (!$area) {
	$list = $mod->areas();
?>
	<div class="colorcal-head">
		<h1><?php echo _('Color Calendar'); ?></h1>
		<div class="colorcal-head-tools">
			<a class="colorcal-coffee" href="https://www.buymeacoffee.com/Apluscom" target="_blank" rel="noopener noreferrer" title="Buy A+ Communications a coffee" aria-label="Buy A+ Communications a coffee"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h12v6a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4V8z"/><path d="M16 9h2.2A2.8 2.8 0 0 1 21 11.8 2.8 2.8 0 0 1 18.2 14.6H16"/><path d="M7 4.5c.4.7.4 1.3 0 2M10 4.5c.4.7.4 1.3 0 2M13 4.5c.4.7.4 1.3 0 2"/></svg></a>
			<a class="btn btn-default" href="config.php?display=colorcal">Refresh</a>
		</div>
	</div>
	<p class="colorcal-lead">Each area has its own calendar. Open one to edit it, or add an area. On the inbound route, pick that area under Color Calendar.</p>
	<?php if ($saved !== '') { ?>
		<div class="colorcal-banner colorcal-banner-ok">Saved. Click Apply Config so the phones use it.</div>
	<?php } ?>
	<?php if (isset($errors[$err])) { ?>
		<div class="colorcal-banner colorcal-banner-bad"><?php echo colorcal_h($errors[$err]); ?></div>
	<?php } ?>
	<div class="colorcal-card">
		<h2>Areas</h2>
		<?php if (!$list) { ?>
			<p>No areas yet. Add one below.</p>
		<?php } else { ?>
			<table class="colorcal-table colorcal-areas">
				<thead>
					<tr>
						<th>Area</th>
						<th>Right now</th>
						<th class="colorcal-destcol">Destination</th>
						<th>Time zone</th>
						<th class="colorcal-go"></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($list as $row) {
						$now = $mod->matchNow((int) $row['id']);
						$liveDest = ($now && !empty($now['dest'])) ? $now['dest'] : $row['default_dest'];
						$destLabel = $mod->destName($liveDest);
					?>
						<tr>
							<td><?php echo colorcal_h($row['name']); ?></td>
							<td>
								<?php if ($now) { ?>
									<span class="colorcal-mark" style="background:<?php echo colorcal_h($now['color']); ?>">&nbsp;</span>
									<?php echo colorcal_h($now['label_name']); ?>
								<?php } else { ?>
									No color
								<?php } ?>
							</td>
							<td class="colorcal-destcol"><?php echo $destLabel !== '' ? colorcal_h($destLabel) : ($liveDest !== '' ? 'Not found' : 'Not set'); ?></td>
							<td class="colorcal-zonecol"><?php
								$zoneClock = $mod->now((int) $row['id'])->format('g:i A');
								if (!empty($row['timezone'])) {
									echo colorcal_h($row['timezone'] . ' · ' . $zoneClock);
								} else {
									echo colorcal_h('PBX time · ' . $zoneClock);
								}
							?></td>
							<td class="colorcal-go">
								<a class="btn btn-default btn-sm" href="config.php?display=colorcal&amp;area=<?php echo (int) $row['id']; ?>">Open</a>
								<form method="post" action="config.php?display=colorcal" class="colorcal-inline">
									<?php echo $tokenField; ?>
									<input type="hidden" name="display" value="colorcal">
									<input type="hidden" name="action" value="delete-area">
									<input type="hidden" name="area" value="<?php echo (int) $row['id']; ?>">
									<button type="submit" class="btn btn-default btn-sm" onclick="return confirm('Delete this area and its colors and days?');">Delete</button>
								</form>
							</td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		<?php } ?>
		<?php if (count($list) > 1) { ?>
			<h2>Copy days</h2>
			<form method="post" action="config.php?display=colorcal" class="colorcal-form colorcal-copy" id="colorcal-copy-form">
				<?php echo $tokenField; ?>
				<input type="hidden" name="display" value="colorcal">
				<input type="hidden" name="action" value="copy-area">
				<p class="colorcal-note">Copies the colors and days from one area onto another. Days already on that area are replaced. The time zone and When no color matches stay as they are.</p>
				<div class="colorcal-custom-row">
					<label for="copy-from">From</label>
					<select class="form-control" id="copy-from" name="from_area">
						<?php
						$copyIndex = 0;
						foreach ($list as $copyRow) {
						?>
							<option value="<?php echo (int) $copyRow['id']; ?>"<?php echo $copyIndex === 0 ? ' selected="selected"' : ''; ?>><?php echo colorcal_h($copyRow['name']); ?></option>
						<?php
							$copyIndex++;
						}
						?>
					</select>
					<label for="copy-onto">onto</label>
					<select class="form-control" id="copy-onto" name="onto_area">
						<?php
						$copyIndex = 0;
						foreach ($list as $copyRow) {
						?>
							<option value="<?php echo (int) $copyRow['id']; ?>"<?php echo $copyIndex === 1 ? ' selected="selected"' : ''; ?>><?php echo colorcal_h($copyRow['name']); ?></option>
						<?php
							$copyIndex++;
						}
						?>
					</select>
					<button type="submit" class="btn btn-default">Copy days</button>
				</div>
			</form>
		<?php } ?>
		<form method="post" action="config.php?display=colorcal" class="colorcal-form">
			<?php echo $tokenField; ?>
			<input type="hidden" name="display" value="colorcal">
			<input type="hidden" name="action" value="add-area">
			<label for="area-name">New area</label>
			<input class="form-control" id="area-name" name="name" type="text" maxlength="40" value="">
			<div class="colorcal-actions">
				<button type="submit" class="btn btn-primary">Add area</button>
			</div>
		</form>
	</div>
<?php } else { ?>
	<p class="colorcal-crumb"><a href="config.php?display=colorcal">Color Calendar</a> / <?php echo colorcal_h($area['name']); ?></p>
	<div class="colorcal-head" id="colorcal-name">
		<div class="colorcal-title">
			<h1><?php echo colorcal_h($area['name']); ?></h1>
			<button type="button" class="colorcal-pencil" id="colorcal-name-open" title="Edit area name" aria-label="Edit area name"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L18.5 9.5a2.1 2.1 0 0 0-3-3L5 17v3z"/><path d="M13.5 6.5l3 3"/></svg></button>
		</div>
		<div class="colorcal-head-tools">
			<a class="colorcal-coffee" href="https://www.buymeacoffee.com/Apluscom" target="_blank" rel="noopener noreferrer" title="Buy A+ Communications a coffee" aria-label="Buy A+ Communications a coffee"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h12v6a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4V8z"/><path d="M16 9h2.2A2.8 2.8 0 0 1 21 11.8 2.8 2.8 0 0 1 18.2 14.6H16"/><path d="M7 4.5c.4.7.4 1.3 0 2M10 4.5c.4.7.4 1.3 0 2M13 4.5c.4.7.4 1.3 0 2"/></svg></a>
			<a class="btn btn-default" id="colorcal-refresh" href="config.php?display=colorcal&amp;area=<?php echo (int) $areaId; ?>&amp;month=<?php echo colorcal_h($month); ?>">Refresh</a>
		</div>
	</div>
	<?php colorcal_notices('name', $focus, $saved, $err, $errors); ?>
	<p class="colorcal-lead">Each color has one destination. For example, add Christmas in red and New Year in green, then put those colors on the days. Point the inbound route at this area. A day with no color uses the normal hours.</p>

	<div class="colorcal-card" id="colorcal-zone">
		<?php colorcal_notices('zone', $focus, $saved, $err, $errors); ?>
		<h2>Time zone</h2>
		<form method="post" action="config.php?display=colorcal" class="colorcal-form colorcal-zone">
			<?php echo $tokenField; ?>
			<input type="hidden" name="display" value="colorcal">
			<input type="hidden" name="area" value="<?php echo (int) $areaId; ?>">
			<input type="hidden" name="action" value="save-timezone">
			<input type="hidden" name="month" value="<?php echo colorcal_h($month); ?>">
			<label for="area-timezone">Time zone</label>
			<select class="form-control" id="area-timezone" name="timezone">
				<option value=""<?php echo empty($area['timezone']) ? ' selected="selected"' : ''; ?>>Use the PBX time</option>
				<?php
				$areaZone = isset($area['timezone']) ? $area['timezone'] : '';
				foreach ($mod->timeZones() as $group => $zones) {
				?>
					<optgroup label="<?php echo colorcal_h($group); ?>">
						<?php foreach ($zones as $zone) { ?>
							<option value="<?php echo colorcal_h($zone); ?>"<?php echo $zone === $areaZone ? ' selected="selected"' : ''; ?>><?php echo colorcal_h($zone); ?></option>
						<?php } ?>
					</optgroup>
				<?php } ?>
			</select>
			<div class="colorcal-actions">
				<button type="submit" class="btn btn-primary">Save</button>
			</div>
			<p class="colorcal-note">Times on this area follow this zone. Use the PBX time when every office is in the same zone.</p>
		</form>
	</div>

	<div class="colorcal-now">
		<?php if ($hit) { ?>
			<span class="colorcal-mark" style="background:<?php echo colorcal_h($hit['color']); ?>">&nbsp;</span>
			<span>A call right now goes to <strong><?php echo colorcal_h($hit['label_name']); ?></strong>, <?php echo colorcal_h(colorcal_dest($mod, $hit['dest'])); ?>.<?php echo $areaZone !== '' ? ' The clock is ' . colorcal_h($areaZone) . '.' : ''; ?></span>
		<?php } else { ?>
			<span class="colorcal-mark" style="background:#cccccc">&nbsp;</span>
			<span>A call right now matches no color<?php echo $defaultDest !== '' ? ', so it goes to ' . colorcal_h(colorcal_dest($mod, $defaultDest)) : ''; ?>.<?php echo $areaZone !== '' ? ' The clock is ' . colorcal_h($areaZone) . '.' : ''; ?></span>
		<?php } ?>
	</div>

	<div class="colorcal-card" id="colorcal-colors">
		<?php colorcal_notices('colors', $focus, $saved, $err, $errors); ?>
		<h2>Colors</h2>
		<?php if ($labels) { ?>
			<table class="colorcal-table">
				<thead>
					<tr>
						<th class="colorcal-markcol">Color</th>
						<th>Name</th>
						<th>Destination</th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($labels as $label) { ?>
						<tr>
							<td class="colorcal-markcol"><span class="colorcal-mark" style="background:<?php echo colorcal_h($label['color']); ?>">&nbsp;</span></td>
							<td><?php echo colorcal_h($label['name']); ?></td>
							<td><?php echo colorcal_h(colorcal_dest($mod, $label['dest'])); ?></td>
							<td>
								<a class="btn btn-default btn-sm" href="config.php?display=colorcal&amp;area=<?php echo (int) $areaId; ?>&amp;month=<?php echo colorcal_h($month); ?>&amp;edit_label=<?php echo (int) $label['id']; ?>#colorcal-colors">Edit</a>
								<form method="post" action="config.php?display=colorcal" class="colorcal-inline">
									<?php echo $tokenField; ?>
									<input type="hidden" name="display" value="colorcal">
									<input type="hidden" name="area" value="<?php echo (int) $areaId; ?>">
									<input type="hidden" name="action" value="delete-label">
									<input type="hidden" name="month" value="<?php echo colorcal_h($month); ?>">
									<input type="hidden" name="id" value="<?php echo (int) $label['id']; ?>">
									<button type="submit" class="btn btn-default btn-sm" onclick="return confirm('Delete this color and the days that use it?');">Delete</button>
								</form>
							</td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		<?php } else { ?>
			<p>No colors yet. Add one below.</p>
		<?php } ?>

		<form method="post" action="config.php?display=colorcal" class="colorcal-form">
			<?php echo $tokenField; ?>
			<input type="hidden" name="display" value="colorcal">
									<input type="hidden" name="area" value="<?php echo (int) $areaId; ?>">
			<input type="hidden" name="action" value="save-label">
			<input type="hidden" name="month" value="<?php echo colorcal_h($month); ?>">
			<input type="hidden" name="id" value="<?php echo (int) $labelId; ?>">
			<label for="label-name"><?php echo $labelId ? 'Edit color' : 'New color'; ?></label>
			<input class="form-control" id="label-name" name="name" type="text" maxlength="40" value="<?php echo colorcal_h($labelName); ?>">
			<label for="label-color">Color</label>
			<div class="colorcal-colors">
				<input id="label-color" name="color" type="color" value="<?php echo colorcal_h($labelColor); ?>">
				<?php foreach ($presets as $preset) { ?>
					<button type="button" class="colorcal-swatch" data-color="<?php echo colorcal_h($preset); ?>" style="background:<?php echo colorcal_h($preset); ?>"></button>
				<?php } ?>
			</div>
			<label>Destination</label>
			<div class="colorcal-dest">
				<?php echo drawselects($labelDest, 1, false, false, '', true); ?>
			</div>
			<div class="colorcal-actions">
				<button type="submit" class="btn btn-primary"><?php echo $labelId ? 'Save color' : 'Add color'; ?></button>
				<?php if ($labelId) { ?>
					<a class="btn btn-default" href="config.php?display=colorcal&amp;area=<?php echo (int) $areaId; ?>&amp;month=<?php echo colorcal_h($month); ?>#colorcal-colors">Cancel</a>
				<?php } ?>
			</div>
		</form>
	</div>

	<div class="colorcal-card" id="colorcal-default">
		<?php colorcal_notices('default', $focus, $saved, $err, $errors); ?>
		<h2>When no color matches</h2>
		<form method="post" action="config.php?display=colorcal" class="colorcal-form">
			<?php echo $tokenField; ?>
			<input type="hidden" name="display" value="colorcal">
									<input type="hidden" name="area" value="<?php echo (int) $areaId; ?>">
			<input type="hidden" name="action" value="save-default">
			<input type="hidden" name="month" value="<?php echo colorcal_h($month); ?>">
			<div class="colorcal-dest">
				<?php echo drawselects($defaultDest, 0, false, false, '', true); ?>
			</div>
			<div class="colorcal-actions">
				<button type="submit" class="btn btn-primary">Save</button>
			</div>
			<p class="colorcal-note">Use the time condition you already use for open and closed hours. Until this is set, a call on a plain day hangs up.</p>
		</form>
	</div>

	<div class="colorcal-card" id="colorcal-calendar">
		<?php colorcal_notices('cal', $focus, $saved, $err, $errors); ?>
		<div class="colorcal-monthbar" id="colorcal-monthbar" data-area="<?php echo (int) $areaId; ?>">
			<a class="btn btn-default" href="config.php?display=colorcal&amp;area=<?php echo (int) $areaId; ?>&amp;month=<?php echo colorcal_h($prev->format('Y-m')); ?>#colorcal-calendar">&larr;</a>
			<div class="colorcal-monthmid">
				<select class="form-control" id="colorcal-jump-month">
					<?php
					$jumpMonth = (int) $first->format('n');
					for ($m = 1; $m <= 12; $m++) {
						$stamp = mktime(0, 0, 0, $m, 1, 2026);
					?>
						<option value="<?php echo sprintf('%02d', $m); ?>"<?php echo $m === $jumpMonth ? ' selected="selected"' : ''; ?>><?php echo colorcal_h(date('F', $stamp)); ?></option>
					<?php } ?>
				</select>
				<select class="form-control" id="colorcal-jump-year">
					<?php
					$viewYear = (int) $first->format('Y');
					$yearFrom = min((int) $areaNow->format('Y') - 1, $viewYear);
					$yearTo = max((int) $areaNow->format('Y') + 6, $viewYear);
					for ($y = $yearFrom; $y <= $yearTo; $y++) {
					?>
						<option value="<?php echo (int) $y; ?>"<?php echo $y === $viewYear ? ' selected="selected"' : ''; ?>><?php echo (int) $y; ?></option>
					<?php } ?>
				</select>
				<a class="btn btn-default" href="config.php?display=colorcal&amp;area=<?php echo (int) $areaId; ?>&amp;month=<?php echo colorcal_h($areaNow->format('Y-m')); ?>#colorcal-calendar">Today</a>
			</div>
			<a class="btn btn-default" href="config.php?display=colorcal&amp;area=<?php echo (int) $areaId; ?>&amp;month=<?php echo colorcal_h($next->format('Y-m')); ?>#colorcal-calendar">&rarr;</a>
		</div>
		<div class="colorcal-grid<?php echo $labels ? '' : ' colorcal-grid-locked'; ?>">
			<?php foreach ($dows as $dow) { ?>
				<div class="colorcal-dow"><?php echo colorcal_h($dow); ?></div>
			<?php } ?>
			<?php
			$sawOverlap = false;
			for ($i = 0; $i < 42; $i++) {
				$day = clone $gridStart;
				$day->modify('+' . $i . ' days');
				$iso = $day->format('Y-m-d');
				$dayEvents = array();
				foreach ($events as $event) {
					if ($mod->coversDay($event, $iso)) {
						$dayEvents[] = $event;
					}
				}
				$winner = count($dayEvents) >= 2 ? $mod->dayWinner($dayEvents, $iso, $areaId) : null;
				if ($winner) {
					$sawOverlap = true;
				}
				$classes = 'colorcal-day';
				if ($day->format('Y-m') !== $month) {
					$classes .= ' colorcal-day-out';
				}
				if ($iso === $today) {
					$classes .= ' colorcal-day-today';
				}
				if ($dayEvents) {
					$classes .= ' colorcal-day-marked';
				}
				$mark = $dayEvents ? ' style="--colorcal-mark:' . colorcal_h(colorcal_tint($dayEvents[0]['color'])) . ';--colorcal-edge:' . colorcal_h($dayEvents[0]['color']) . '"' : '';
			?>
				<div class="<?php echo colorcal_h($classes); ?>" data-date="<?php echo colorcal_h($iso); ?>"<?php echo $mark; ?>>
					<div class="colorcal-daynum"><?php echo (int) $day->format('j'); ?></div>
					<?php foreach ($dayEvents as $event) {
						$chip = $event['title'] !== '' ? $event['title'] : $event['label_name'];
						$fg = $mod->textOn($event['color']);
						$hover = colorcal_time_title($event);
					?>
						<button type="button" class="colorcal-chip colorcal-edit" style="background:<?php echo colorcal_h($event['color']); ?>;color:<?php echo colorcal_h($fg); ?>"<?php echo $hover !== '' ? ' title="' . colorcal_h($hover) . '"' : ''; ?><?php echo colorcal_event_attrs($event, $mod); ?>><?php echo colorcal_h($chip); ?></button>
					<?php } ?>
					<?php if ($winner) {
						$winName = $winner['title'] !== '' ? $winner['title'] : $winner['label_name'];
						$winDest = colorcal_dest($mod, $winner['dest']);
					?>
						<p class="colorcal-winner" title="<?php echo colorcal_h($winName . ' answers the call. ' . $winDest); ?>">Answers: <?php echo colorcal_h($winName); ?></p>
					<?php } ?>
				</div>
			<?php } ?>
		</div>
		<?php if (!$labels) { ?>
			<p class="colorcal-note">Add a color above. The calendar opens after that.</p>
		<?php } elseif ($sawOverlap) { ?>
			<p class="colorcal-note">A day with two colors at the same time names the one that answers the call. Click a color bar to change it.</p>
		<?php } else { ?>
			<p class="colorcal-note">Click a date to add it. Click a color bar to change it. A day can hold two colors.</p>
		<?php } ?>
		<p class="colorcal-banner colorcal-banner-bad" id="colorcal-daymsg" hidden="hidden"></p>
	</div>

	<div class="colorcal-pop<?php echo $err === 'area' ? ' is-open' : ''; ?>" id="colorcal-name-pop">
		<div class="colorcal-pop-box" role="dialog" aria-labelledby="colorcal-name-title">
			<div class="colorcal-pop-head">
				<h2 id="colorcal-name-title">Area name</h2>
				<button type="button" class="colorcal-pop-x" id="colorcal-name-close" aria-label="Close">&times;</button>
			</div>
			<?php if ($err === 'area' && isset($errors[$err])) { ?>
				<div class="colorcal-banner colorcal-banner-bad"><?php echo colorcal_h($errors[$err]); ?></div>
			<?php } ?>
			<form method="post" action="config.php?display=colorcal" class="colorcal-form" id="colorcal-name-form">
				<?php echo $tokenField; ?>
				<input type="hidden" name="display" value="colorcal">
				<input type="hidden" name="action" value="rename-area">
				<input type="hidden" name="area" value="<?php echo (int) $areaId; ?>">
				<input type="hidden" name="month" value="<?php echo colorcal_h($month); ?>">
				<label for="rename-area">Name</label>
				<input class="form-control" id="rename-area" name="name" type="text" maxlength="40" required="required" value="<?php echo colorcal_h($area['name']); ?>">
				<div class="colorcal-actions">
					<button type="submit" class="btn btn-primary">Save name</button>
					<button type="button" class="btn btn-default" id="colorcal-name-cancel">Cancel</button>
				</div>
			</form>
		</div>
	</div>

	<div class="colorcal-pop<?php echo $eventId ? ' is-open' : ''; ?>" id="colorcal-pop">
		<div class="colorcal-pop-box" role="dialog" aria-labelledby="colorcal-pop-title">
			<div class="colorcal-pop-head">
				<h2 id="colorcal-pop-title"><?php echo $eventId ? 'Edit a day' : 'Add a day'; ?></h2>
				<button type="button" class="colorcal-pop-x" id="colorcal-pop-close" aria-label="Close">&times;</button>
			</div>
			<p class="colorcal-pop-date" id="colorcal-pop-date"><?php echo $eventStart !== '' ? colorcal_h(date('F j, Y', strtotime($eventStart))) : ''; ?></p>
			<?php if (!$labels) { ?>
				<p>Add a color first.</p>
				<div class="colorcal-actions">
					<button type="button" class="btn btn-default" id="colorcal-pop-cancel">Close</button>
				</div>
			<?php } else { ?>
				<form method="post" action="config.php?display=colorcal" class="colorcal-form" id="colorcal-event-form">
					<?php echo $tokenField; ?>
					<input type="hidden" name="display" value="colorcal">
									<input type="hidden" name="area" value="<?php echo (int) $areaId; ?>">
					<input type="hidden" name="action" value="save-event">
					<input type="hidden" name="month" value="<?php echo colorcal_h($month); ?>">
					<input type="hidden" name="id" id="event-id" value="<?php echo (int) $eventId; ?>">
					<label for="event-label">Color</label>
					<select class="form-control" id="event-label" name="label_id">
						<?php foreach ($labels as $label) { ?>
							<option value="<?php echo (int) $label['id']; ?>"<?php echo (int) $label['id'] === $eventLabelId ? ' selected="selected"' : ''; ?>><?php echo colorcal_h($label['name']); ?></option>
						<?php } ?>
					</select>
					<label for="event-title">Name on the calendar</label>
					<input class="form-control" id="event-title" name="title" type="text" maxlength="40" value="<?php echo colorcal_h($eventTitle); ?>" placeholder="Leave blank to use the color name">
					<label class="colorcal-check"><input id="event-custom" name="custom" type="checkbox" value="1"<?php echo $eventCustom ? ' checked="checked"' : ''; ?>> Custom</label>
					<div id="colorcal-custom"<?php echo $eventCustom ? '' : ' hidden="hidden"'; ?>>
						<select class="form-control" id="event-kind" name="custom_kind">
							<option value="nth"<?php echo $eventKind === 'nth' ? ' selected="selected"' : ''; ?>>Weekday in a month</option>
							<option value="easter"<?php echo $eventKind === 'easter' ? ' selected="selected"' : ''; ?>>Easter Sunday</option>
							<option value="goodfriday"<?php echo $eventKind === 'goodfriday' ? ' selected="selected"' : ''; ?>>Good Friday</option>
						</select>
						<div class="colorcal-custom-row" id="colorcal-nth-row"<?php echo $eventKind === 'nth' ? '' : ' hidden="hidden"'; ?>>
							<select class="form-control" id="event-nth" name="nth">
								<?php foreach (array(1 => '1st', 2 => '2nd', 3 => '3rd', 4 => '4th', 5 => '5th', -1 => 'Last') as $nthValue => $nthLabel) { ?>
									<option value="<?php echo (int) $nthValue; ?>"<?php echo (int) $nthValue === $eventNth ? ' selected="selected"' : ''; ?>><?php echo colorcal_h($nthLabel); ?></option>
								<?php } ?>
							</select>
							<select class="form-control" id="event-weekday" name="weekday">
								<?php foreach (array('Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday') as $weekdayValue => $weekdayLabel) { ?>
									<option value="<?php echo (int) $weekdayValue; ?>"<?php echo (int) $weekdayValue === $eventWeekday ? ' selected="selected"' : ''; ?>><?php echo colorcal_h($weekdayLabel); ?></option>
								<?php } ?>
							</select>
							<span>of</span>
							<select class="form-control" id="event-month" name="rule_month">
								<?php foreach (array(1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December') as $monthValue => $monthLabel) { ?>
									<option value="<?php echo (int) $monthValue; ?>"<?php echo (int) $monthValue === $eventMonth ? ' selected="selected"' : ''; ?>><?php echo colorcal_h($monthLabel); ?></option>
								<?php } ?>
							</select>
						</div>
					</div>
					<div id="colorcal-start">
						<label for="event-start" id="event-start-label"><?php echo $eventCustom ? 'Year' : 'Starts'; ?></label>
						<input class="form-control" id="event-start" name="start_date" type="date" value="<?php echo colorcal_h($eventStart); ?>" required="required">
					</div>
					<div id="colorcal-end"<?php echo $eventCustom ? ' hidden="hidden"' : ''; ?>>
						<label for="event-end">Through</label>
						<input class="form-control" id="event-end" name="end_date" type="date" value="<?php echo colorcal_h($eventEnd); ?>"<?php echo $eventCustom ? '' : ' required="required"'; ?>>
					</div>
					<div id="colorcal-times"<?php echo $eventAllDay ? ' hidden="hidden"' : ''; ?>>
						<label for="event-start-time">Start time</label>
						<input class="form-control" id="event-start-time" name="start_time" type="time" value="<?php echo colorcal_h($eventStartTime); ?>">
						<label for="event-end-time">End time</label>
						<input class="form-control" id="event-end-time" name="end_time" type="time" value="<?php echo colorcal_h($eventEndTime); ?>">
					</div>
					<label class="colorcal-check"><input id="event-allday" name="allday" type="checkbox" value="1"<?php echo $eventAllDay ? ' checked="checked"' : ''; ?>> All day</label>
					<label class="colorcal-check"><input id="event-yearly" name="yearly" type="checkbox" value="1"<?php echo $eventYearly ? ' checked="checked"' : ''; ?>> Every year</label>
					<div class="colorcal-actions">
						<button type="submit" class="btn btn-primary" id="colorcal-save"><?php echo $eventId ? 'Save day' : 'Add day'; ?></button>
						<button type="button" class="btn btn-default" id="colorcal-pop-cancel">Cancel</button>
					</div>
					<p class="colorcal-note">For Thanksgiving, check Custom and choose the 4th Thursday of November. Easter Sunday and Good Friday are in that same list. Leave Every year checked.</p>
				</form>
				<form method="post" action="config.php?display=colorcal" id="colorcal-delete-form"<?php echo $eventId ? '' : ' hidden="hidden"'; ?>>
					<?php echo $tokenField; ?>
					<input type="hidden" name="display" value="colorcal">
									<input type="hidden" name="area" value="<?php echo (int) $areaId; ?>">
					<input type="hidden" name="action" value="delete-event">
					<input type="hidden" name="month" value="<?php echo colorcal_h($month); ?>">
					<input type="hidden" name="id" id="event-delete-id" value="<?php echo (int) $eventId; ?>">
					<button type="submit" class="btn btn-default">Delete</button>
				</form>
			<?php } ?>
		</div>
	</div>

	<div class="colorcal-pop colorcal-saving" id="colorcal-saving" role="alertdialog" aria-labelledby="colorcal-saving-title">
		<div class="colorcal-pop-box">
			<h2 id="colorcal-saving-title">Saving the day</h2>
			<p class="colorcal-pop-date">This takes a few seconds.</p>
		</div>
	</div>

	<?php if ($events) { ?>
		<div class="colorcal-card">
			<h2>All days</h2>
			<table class="colorcal-table">
				<thead>
					<tr>
						<th class="colorcal-markcol"></th>
						<th>Name</th>
						<th>When</th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($events as $event) {
						$colorName = $event['label_name'];
						if ($colorName === '' && $event['title'] !== '') {
							$colorName = $event['title'];
						}
					?>
						<tr>
							<td class="colorcal-markcol"><span class="colorcal-mark" style="background:<?php echo colorcal_h($event['color']); ?>">&nbsp;</span></td>
							<td class="colorcal-dayname"><?php echo colorcal_h($colorName); ?></td>
							<td><?php echo colorcal_h($mod->whenText($event)); ?></td>
							<td>
								<button type="button" class="btn btn-default btn-sm colorcal-edit"<?php echo colorcal_event_attrs($event, $mod); ?>>Edit</button>
								<form method="post" action="config.php?display=colorcal" class="colorcal-inline">
									<?php echo $tokenField; ?>
									<input type="hidden" name="display" value="colorcal">
									<input type="hidden" name="area" value="<?php echo (int) $areaId; ?>">
									<input type="hidden" name="action" value="delete-event">
									<input type="hidden" name="month" value="<?php echo colorcal_h($month); ?>">
									<input type="hidden" name="id" value="<?php echo (int) $event['id']; ?>">
									<button type="submit" class="btn btn-default btn-sm">Delete</button>
								</form>
							</td>
						</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	<?php } ?>
<?php } ?>
	<?php
		$colorcalVersion = '';
		if (function_exists('module_getinfo')) {
			$colorcalInfo = module_getinfo('colorcal');
			if (isset($colorcalInfo['colorcal']['version'])) {
				$colorcalVersion = $colorcalInfo['colorcal']['version'];
			}
		}
		if ($colorcalVersion === '' && is_readable(__DIR__ . '/module.xml')) {
			$colorcalXml = @simplexml_load_file(__DIR__ . '/module.xml');
			if ($colorcalXml && isset($colorcalXml->version)) {
				$colorcalVersion = (string) $colorcalXml->version;
			}
		}
		$colorcalNewer = '';
		$colorcalRemote = colorcal_remote_version();
		if ($colorcalVersion !== '' && $colorcalRemote !== '' && version_compare($colorcalRemote, $colorcalVersion, '>')) {
			$colorcalNewer = $colorcalRemote;
		}
	?>
	<p class="colorcal-credit">
		<span>This module is by A+ Communications, <a href="mailto:christic@apluscom.net">christic@apluscom.net</a></span>
		<?php if ($colorcalVersion !== '') { ?>
			<span class="colorcal-version">Version <?php echo colorcal_h($colorcalVersion); ?><?php if ($colorcalNewer !== '') { ?> · <a href="https://github.com/christic/colorcal">Version <?php echo colorcal_h($colorcalNewer); ?> is ready</a><?php } ?></span>
		<?php } ?>
	</p>
</div>
<link rel="stylesheet" href="modules/colorcal/assets/css/colorcal.css?v=27">
<script src="modules/colorcal/assets/js/colorcal.js?v=18"></script>
