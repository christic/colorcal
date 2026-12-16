<?php
namespace FreePBX\modules;

class Colorcal implements \BMO {
	private $FreePBX;
	public $error = '';
	public $sticky = array();

	public function __construct($freepbx = null) {
		$this->FreePBX = $freepbx;
	}

	public static function myDialplanHooks() {
		return true;
	}

	public function install() {
		$db = $this->FreePBX->Database;
		$db->query('CREATE TABLE IF NOT EXISTS colorcal_label (
			id INT NOT NULL AUTO_INCREMENT,
			name VARCHAR(40) NOT NULL,
			color CHAR(7) NOT NULL,
			dest VARCHAR(190) NOT NULL,
			PRIMARY KEY (id)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
		$db->query('CREATE TABLE IF NOT EXISTS colorcal_event (
			id INT NOT NULL AUTO_INCREMENT,
			label_id INT NOT NULL,
			title VARCHAR(40) NOT NULL DEFAULT \'\',
			start_at DATETIME NOT NULL,
			end_at DATETIME NOT NULL,
			allday TINYINT NOT NULL DEFAULT 1,
			yearly TINYINT NOT NULL DEFAULT 1,
			PRIMARY KEY (id),
			KEY label_id (label_id)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
		$db->query('CREATE TABLE IF NOT EXISTS colorcal_setting (
			keyword VARCHAR(40) NOT NULL,
			value VARCHAR(190) NOT NULL DEFAULT \'\',
			PRIMARY KEY (keyword)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
		$this->migrateAreas();
	}

	public function uninstall() {
		$db = $this->FreePBX->Database;
		$db->query('DROP TABLE IF EXISTS colorcal_event');
		$db->query('DROP TABLE IF EXISTS colorcal_label');
		$db->query('DROP TABLE IF EXISTS colorcal_setting');
		$db->query('DROP TABLE IF EXISTS colorcal_area');
	}

	public function backup() {
		return array(
			'areas' => $this->areas(),
			'labels' => $this->labels(),
			'events' => $this->eventRows(),
			'default_dest' => $this->getSetting('default_dest'),
		);
	}

	public function restore($backup) {
		if (!is_array($backup)) {
			return;
		}
		if (isset($backup['data']) && is_array($backup['data'])) {
			$backup = $backup['data'];
		}
		if (!isset($backup['labels']) || !is_array($backup['labels'])) {
			return;
		}
		$this->install();
		$db = $this->FreePBX->Database;
		$db->query('DELETE FROM colorcal_event');
		$db->query('DELETE FROM colorcal_label');
		$db->query('DELETE FROM colorcal_area');
		if (!empty($backup['areas']) && is_array($backup['areas'])) {
			$area = $db->prepare('INSERT INTO colorcal_area (id, name, default_dest, timezone) VALUES (?, ?, ?, ?)');
			foreach ($backup['areas'] as $row) {
				$area->execute(array(
					(int) $row['id'],
					$row['name'],
					isset($row['default_dest']) ? $row['default_dest'] : '',
					$this->timeZoneOf(array('timezone' => isset($row['timezone']) ? $row['timezone'] : '')),
				));
			}
		}
		$label = $db->prepare('INSERT INTO colorcal_label (id, name, color, dest, area_id) VALUES (?, ?, ?, ?, ?)');
		foreach ($backup['labels'] as $row) {
			$label->execute(array(
				(int) $row['id'],
				$row['name'],
				$row['color'],
				$row['dest'],
				isset($row['area_id']) ? (int) $row['area_id'] : 0,
			));
		}
		if (!empty($backup['events']) && is_array($backup['events'])) {
			$event = $db->prepare('INSERT INTO colorcal_event (id, label_id, title, start_at, end_at, allday, yearly, rule, nth, weekday) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
			foreach ($backup['events'] as $row) {
				$event->execute(array(
					(int) $row['id'],
					(int) $row['label_id'],
					isset($row['title']) ? $row['title'] : '',
					$row['start_at'],
					$row['end_at'],
					(int) $row['allday'],
					(int) $row['yearly'],
					$this->cleanRule(isset($row['rule']) ? $row['rule'] : 'date'),
					isset($row['nth']) ? (int) $row['nth'] : 0,
					isset($row['weekday']) ? (int) $row['weekday'] : 0,
				));
			}
		}
		$dest = isset($backup['default_dest']) ? $backup['default_dest'] : '';
		$this->setSetting('default_dest', $this->cleanDest($dest) ? $dest : '');
		$this->migrateAreas();
		$this->markReload();
	}

	public function doConfigPageInit($page) {
		if ($page !== 'colorcal' || empty($_POST['action'])) {
			return;
		}
		$action = $_POST['action'];
		$month = $this->cleanMonth(isset($_POST['month']) ? $_POST['month'] : '');
		$area = isset($_POST['area']) ? (int) $_POST['area'] : 0;
		if ($action === 'add-area') {
			$name = $this->cleanName(isset($_POST['name']) ? $_POST['name'] : '');
			if ($name === '') {
				$this->error = 'area';
				return;
			}
			$this->FreePBX->Database->prepare('INSERT INTO colorcal_area (name, default_dest) VALUES (?, ?)')
				->execute(array($name, ''));
			$id = (int) $this->FreePBX->Database->lastInsertId();
			$this->markReload();
			$this->redirect($month, '', '1', $id);
		}
		if ($action === 'rename-area') {
			$name = $this->cleanName(isset($_POST['name']) ? $_POST['name'] : '');
			if ($name === '') {
				$this->error = 'area';
				return;
			}
			if ($area > 0 && $this->area($area)) {
				$this->FreePBX->Database->prepare('UPDATE colorcal_area SET name = ? WHERE id = ?')
					->execute(array($name, $area));
				$this->markReload();
			}
			$this->redirect($month, '', '1', $area);
		}
		if ($action === 'save-timezone') {
			if ($this->area($area)) {
				$zone = $this->timeZoneOf(array('timezone' => isset($_POST['timezone']) ? $_POST['timezone'] : ''));
				$this->FreePBX->Database->prepare('UPDATE colorcal_area SET timezone = ? WHERE id = ?')
					->execute(array($zone, $area));
				$this->markReload();
			}
			$this->redirect($month, '', '1', $area);
		}
		if ($action === 'copy-area') {
			$from = isset($_POST['from_area']) ? (int) $_POST['from_area'] : 0;
			$onto = isset($_POST['onto_area']) ? (int) $_POST['onto_area'] : 0;
			if ($from < 1 || $onto < 1 || $from === $onto || !$this->area($from) || !$this->area($onto)) {
				$this->error = 'copy';
				return;
			}
			$labels = $this->labels($from);
			if (!$labels) {
				$this->error = 'empty';
				return;
			}
			$db = $this->FreePBX->Database;
			try {
				$db->beginTransaction();
				$db->prepare(
					'DELETE e FROM colorcal_event e INNER JOIN colorcal_label l ON l.id = e.label_id WHERE l.area_id = ?'
				)->execute(array($onto));
				$db->prepare('DELETE FROM colorcal_label WHERE area_id = ?')->execute(array($onto));
				$map = array();
				$insertLabel = $db->prepare('INSERT INTO colorcal_label (name, color, dest, area_id) VALUES (?, ?, ?, ?)');
				foreach ($labels as $label) {
					$insertLabel->execute(array($label['name'], $label['color'], $label['dest'], $onto));
					$map[(int) $label['id']] = (int) $db->lastInsertId();
				}
				$insertEvent = $db->prepare(
					'INSERT INTO colorcal_event (label_id, title, start_at, end_at, allday, yearly, rule, nth, weekday) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
				);
				foreach ($this->events($from) as $event) {
					$old = (int) $event['label_id'];
					if (!isset($map[$old])) {
						continue;
					}
					$insertEvent->execute(array(
						$map[$old],
						isset($event['title']) ? $event['title'] : '',
						$event['start_at'],
						$event['end_at'],
						(int) $event['allday'],
						(int) $event['yearly'],
						$this->cleanRule(isset($event['rule']) ? $event['rule'] : 'date'),
						isset($event['nth']) ? (int) $event['nth'] : 0,
						isset($event['weekday']) ? (int) $event['weekday'] : 0,
					));
				}
				$db->commit();
			} catch (\Exception $e) {
				if (method_exists($db, 'inTransaction') && $db->inTransaction()) {
					$db->rollBack();
				}
				$this->error = 'copy';
				return;
			}
			$this->markReload();
			$this->redirect($month, '', '1', 0);
		}
		if ($action === 'delete-area') {
			if ($area > 0) {
				$this->FreePBX->Database->prepare(
					'DELETE e FROM colorcal_event e INNER JOIN colorcal_label l ON l.id = e.label_id WHERE l.area_id = ?'
				)->execute(array($area));
				$this->FreePBX->Database->prepare('DELETE FROM colorcal_label WHERE area_id = ?')->execute(array($area));
				$this->FreePBX->Database->prepare('DELETE FROM colorcal_area WHERE id = ?')->execute(array($area));
				$this->markReload();
			}
			$this->redirect($month, '', '1', 0);
		}
		if ($action === 'save-default') {
			if (!$this->area($area)) {
				return;
			}
			$dest = $this->postedDest(0);
			if ($dest === '') {
				$this->error = 'dest';
				$this->sticky = array('which' => 'default', 'dest' => '');
				return;
			}
			$this->FreePBX->Database->prepare('UPDATE colorcal_area SET default_dest = ? WHERE id = ?')
				->execute(array($dest, $area));
			$this->markReload();
			$this->redirect($month, '', '1', $area);
		}
		if ($action === 'save-label') {
			$this->saveLabel($month);
		}
		if ($action === 'delete-label') {
			$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
			if ($id > 0) {
				$db = $this->FreePBX->Database;
				$db->prepare('DELETE FROM colorcal_event WHERE label_id = ?')->execute(array($id));
				$db->prepare('DELETE FROM colorcal_label WHERE id = ?')->execute(array($id));
				$this->markReload();
			}
			$this->redirect($month, '');
		}
		if ($action === 'save-event') {
			$this->saveEvent($month);
		}
		if ($action === 'delete-event') {
			$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
			if ($id > 0) {
				$this->FreePBX->Database->prepare('DELETE FROM colorcal_event WHERE id = ?')->execute(array($id));
				$this->markReload();
			}
			$this->redirect($month, '');
		}
	}

	public function getActionBar($request) {
		return array();
	}

	public function doDialplanHook(&$ext, $engine, $priority) {
		try {
			$this->writeDialplan($ext);
		} catch (\Exception $e) {
			$ext->add('colorcal-check', 's', '', new \ext_noop('Color Calendar is not ready'));
			$ext->add('colorcal-check', 's', '', new \ext_hangup());
		}
	}

	public function ready() {
		try {
			$this->FreePBX->Database->query('SELECT id FROM colorcal_label LIMIT 1');
			return true;
		} catch (\Exception $e) {
			return false;
		}
	}

	public function areas() {
		try {
			return $this->rows('SELECT id, name, default_dest, timezone FROM colorcal_area ORDER BY id');
		} catch (\Exception $e) {
			return array();
		}
	}

	public function area($id) {
		$rows = $this->rows('SELECT id, name, default_dest, timezone FROM colorcal_area WHERE id = ?', array((int) $id));
		return isset($rows[0]) ? $rows[0] : null;
	}

	public function labels($areaId = 0) {
		if ($areaId) {
			return $this->rows(
				'SELECT id, area_id, name, color, dest FROM colorcal_label WHERE area_id = ? ORDER BY name, id',
				array((int) $areaId)
			);
		}
		return $this->rows('SELECT id, area_id, name, color, dest FROM colorcal_label ORDER BY name, id');
	}

	public function label($id) {
		$rows = $this->rows('SELECT id, area_id, name, color, dest FROM colorcal_label WHERE id = ?', array((int) $id));
		return isset($rows[0]) ? $rows[0] : null;
	}

	public function event($id) {
		$rows = $this->rows(
			'SELECT e.id, e.label_id, e.title, e.start_at, e.end_at, e.allday, e.yearly, e.rule, e.nth, e.weekday,
				l.name AS label_name, l.color, l.dest, l.area_id
			FROM colorcal_event e
			JOIN colorcal_label l ON l.id = e.label_id
			WHERE e.id = ?',
			array((int) $id)
		);
		return isset($rows[0]) ? $rows[0] : null;
	}

	public function events($areaId = 0) {
		$sql = 'SELECT e.id, e.label_id, e.title, e.start_at, e.end_at, e.allday, e.yearly, e.rule, e.nth, e.weekday,
				l.name AS label_name, l.color, l.dest, l.area_id
			FROM colorcal_event e
			JOIN colorcal_label l ON l.id = e.label_id';
		$params = array();
		if ($areaId) {
			$sql .= ' WHERE l.area_id = ?';
			$params[] = (int) $areaId;
		}
		$sql .= ' ORDER BY e.start_at, e.id';
		return $this->rows($sql, $params);
	}

	public function defaultDest($areaId = 0) {
		if ($areaId) {
			$area = $this->area($areaId);
			return $area ? $area['default_dest'] : '';
		}
		return $this->getSetting('default_dest');
	}

	public function now($areaId = 0) {
		$zone = '';
		if ($areaId) {
			$area = $this->area($areaId);
			if ($area) {
				$zone = $this->timeZoneOf($area);
			}
		}
		if ($zone !== '') {
			try {
				return new \DateTime('now', new \DateTimeZone($zone));
			} catch (\Exception $e) {
			}
		}
		return new \DateTime();
	}

	public function timeZones() {
		$groups = array();
		foreach (\DateTimeZone::listIdentifiers() as $zone) {
			$parts = explode('/', $zone, 2);
			$group = count($parts) === 2 ? $parts[0] : 'Other';
			if (!isset($groups[$group])) {
				$groups[$group] = array();
			}
			$groups[$group][] = $zone;
		}
		ksort($groups);
		return $groups;
	}

	public function matchNow($areaId = 0) {
		return $this->matchAt($this->now($areaId), $areaId);
	}

	public function matchAt(\DateTime $when, $areaId = 0) {
		foreach ($this->eventsForDialplan($areaId) as $event) {
			if ($this->coversMoment($when, $event)) {
				return $event;
			}
		}
		return null;
	}

	public function destName($dest) {
		$dest = trim((string) $dest);
		if ($dest === '') {
			return '';
		}
		foreach ($this->destCatalog() as $key => $row) {
			if (!is_array($row)) {
				continue;
			}
			$id = isset($row['destination']) ? $row['destination'] : (string) $key;
			if ($id !== $dest && (string) $key !== $dest) {
				continue;
			}
			$label = $this->formatDest($row);
			if ($label !== '') {
				return $label;
			}
		}
		try {
			$info = $this->FreePBX->Destinations->identifyDestinations(array($dest));
			if (!empty($info[$dest]) && is_array($info[$dest])) {
				$row = reset($info[$dest]);
				if (is_array($row)) {
					$label = $this->formatDest($row);
					if ($label !== '') {
						return $label;
					}
				}
			}
		} catch (\Exception $e) {
			return '';
		}
		return '';
	}

	private function destCatalog() {
		static $catalog = null;
		if ($catalog !== null) {
			return $catalog;
		}
		$catalog = array();
		try {
			$all = $this->FreePBX->Destinations->getAllDestinations();
			if (is_array($all)) {
				$catalog = $all;
			}
		} catch (\Exception $e) {
			$catalog = array();
		}
		return $catalog;
	}

	private function formatDest(array $row) {
		$category = '';
		if (!empty($row['category'])) {
			$category = $row['category'];
		} elseif (!empty($row['name'])) {
			$category = $row['name'];
		}
		$description = !empty($row['description']) ? $row['description'] : '';
		if ($description === '') {
			return $category;
		}
		if ($category !== '' && stripos($description, $category) === false) {
			return $category . ': ' . $description;
		}
		return $description;
	}

	public function coversDay(array $event, $date) {
		$day = \DateTime::createFromFormat('Y-m-d H:i:s', $date . ' 00:00:00');
		if (!$day) {
			return false;
		}
		$next = clone $day;
		$next->modify('+1 day');
		foreach ($this->intervalsForYear($event, (int) $day->format('Y')) as $span) {
			if ($span[0] < $next && $span[1] > $day) {
				return true;
			}
		}
		return false;
	}

	public function dayWinner(array $events, $iso, $areaId = 0) {
		$day = \DateTime::createFromFormat('Y-m-d H:i:s', $iso . ' 00:00:00');
		if (!$day) {
			return null;
		}
		$next = clone $day;
		$next->modify('+1 day');
		$year = (int) $day->format('Y');
		$spans = array();
		foreach ($events as $event) {
			foreach ($this->intervalsForYear($event, $year) as $span) {
				$start = $span[0] > $day ? clone $span[0] : clone $day;
				$end = $span[1] < $next ? clone $span[1] : clone $next;
				if ($start < $end) {
					$spans[] = array('event' => $event, 'start' => $start, 'end' => $end);
				}
			}
		}
		$when = null;
		$count = count($spans);
		for ($i = 0; $i < $count; $i++) {
			for ($j = $i + 1; $j < $count; $j++) {
				if ((int) $spans[$i]['event']['id'] === (int) $spans[$j]['event']['id']) {
					continue;
				}
				if ($spans[$i]['start'] < $spans[$j]['end'] && $spans[$j]['start'] < $spans[$i]['end']) {
					$start = $spans[$i]['start'] > $spans[$j]['start'] ? clone $spans[$i]['start'] : clone $spans[$j]['start'];
					if ($when === null || $start < $when) {
						$when = $start;
					}
				}
			}
		}
		if ($when === null) {
			return null;
		}
		return $this->matchAt($when, $areaId);
	}

	public function whenText(array $event) {
		if ($this->isHoliday($event)) {
			$text = $event['rule'] === 'goodfriday' ? 'Good Friday' : 'Easter Sunday';
			if (empty($event['allday'])) {
				$start = new \DateTime($event['start_at']);
				$end = new \DateTime($event['end_at']);
				$text .= ', ' . $start->format('g:i A') . ' – ' . $end->format('g:i A');
			}
			if (empty($event['yearly'])) {
				$start = new \DateTime($event['start_at']);
				$text .= ', ' . $start->format('Y');
			} else {
				$text .= ', every year';
			}
			return $text;
		}
		if ($this->isNth($event)) {
			$start = new \DateTime($event['start_at']);
			$which = $this->nthName((int) $event['nth']);
			$day = $this->weekdayName((int) $event['weekday']);
			$text = $which . ' ' . $day . ' of ' . $start->format('F');
			if (empty($event['allday'])) {
				$end = new \DateTime($event['end_at']);
				$text .= ', ' . $start->format('g:i A') . ' – ' . $end->format('g:i A');
			}
			if (empty($event['yearly'])) {
				$text .= ', ' . $start->format('Y');
			} else {
				$text .= ', every year';
			}
			return $text;
		}
		$start = new \DateTime($event['start_at']);
		$end = new \DateTime($event['end_at']);
		if (!empty($event['allday'])) {
			$last = clone $end;
			$last->modify('-1 day');
			$text = $start->format('M j');
			if ($last->format('Y-m-d') !== $start->format('Y-m-d')) {
				$text .= ' – ' . $last->format('M j');
			}
			if (empty($event['yearly'])) {
				$text .= ', ' . $start->format('Y');
			}
		} else {
			$text = $start->format('M j, g:i A') . ' – ' . $end->format('M j, g:i A');
			if (empty($event['yearly'])) {
				$text .= ', ' . $start->format('Y');
			}
		}
		if (!empty($event['yearly'])) {
			$text .= ', every year';
		}
		return $text;
	}

	public function formEndDate(array $event) {
		$end = new \DateTime($event['end_at']);
		if (!empty($event['allday'])) {
			$end->modify('-1 day');
		}
		return $end->format('Y-m-d');
	}

	public function describeDest($dest) {
		if ($dest === '' || $dest === null) {
			return 'Not set';
		}
		global $active_modules;
		if (is_array($active_modules)) {
			foreach ($active_modules as $rawname => $mod) {
				if ($rawname === 'colorcal') {
					continue;
				}
				$fn = $rawname . '_getdestinfo';
				if (!function_exists($fn)) {
					continue;
				}
				try {
					$info = $fn($dest);
				} catch (\Throwable $e) {
					continue;
				}
				if (is_array($info) && !empty($info['description'])) {
					$cat = !empty($mod['displayname']) ? $mod['displayname'] : $rawname;
					return $cat . ': ' . $info['description'];
				}
			}
		}
		return $dest;
	}

	public function textOn($hex) {
		$hex = ltrim((string) $hex, '#');
		if (strlen($hex) !== 6 || !ctype_xdigit($hex)) {
			return '#ffffff';
		}
		$r = hexdec(substr($hex, 0, 2));
		$g = hexdec(substr($hex, 2, 2));
		$b = hexdec(substr($hex, 4, 2));
		$light = (0.299 * $r) + (0.587 * $g) + (0.114 * $b);
		return $light > 160 ? '#1a1a1a' : '#ffffff';
	}

	public function checkDestinations($dest = true) {
		if ($dest !== true && !is_array($dest)) {
			$dest = array($dest);
		}
		$names = array();
		foreach ($this->areas() as $area) {
			$names[(int) $area['id']] = $area['name'];
		}
		$uses = array();
		foreach ($this->labels() as $label) {
			if ($dest === true || in_array($label['dest'], $dest, true)) {
				$areaName = isset($names[(int) $label['area_id']]) ? $names[(int) $label['area_id']] : '';
				$uses[] = array(
					'dest' => $label['dest'],
					'description' => _('Color Calendar') . ': ' . $areaName . ' (' . $label['name'] . ')',
					'edit_url' => 'config.php?display=colorcal&area=' . (int) $label['area_id'],
				);
			}
		}
		foreach ($this->areas() as $area) {
			if ($area['default_dest'] !== '' && ($dest === true || in_array($area['default_dest'], $dest, true))) {
				$uses[] = array(
					'dest' => $area['default_dest'],
					'description' => _('Color Calendar') . ': ' . $area['name'] . ' (' . _('no color matches') . ')',
					'edit_url' => 'config.php?display=colorcal&area=' . (int) $area['id'],
				);
			}
		}
		return $uses;
	}

	public function changeDestination($old, $new) {
		$old = $this->cleanDest($old);
		$new = $this->cleanDest($new);
		if ($old === '' || $new === '') {
			return 0;
		}
		$count = 0;
		$db = $this->FreePBX->Database;
		$sth = $db->prepare('UPDATE colorcal_label SET dest = ? WHERE dest = ?');
		$sth->execute(array($new, $old));
		$count += $sth->rowCount();
		$sth = $db->prepare('UPDATE colorcal_area SET default_dest = ? WHERE default_dest = ?');
		$sth->execute(array($new, $old));
		$count += $sth->rowCount();
		if ($this->getSetting('default_dest') === $old) {
			$this->setSetting('default_dest', $new);
			$count++;
		}
		if ($count > 0) {
			$this->markReload();
		}
		return $count;
	}

	private function saveLabel($month) {
		$name = $this->cleanName(isset($_POST['name']) ? $_POST['name'] : '');
		$color = $this->cleanColor(isset($_POST['color']) ? $_POST['color'] : '');
		$dest = $this->postedDest(1);
		if ($name === '') {
			$this->error = 'name';
			$this->sticky = array('which' => 'label', 'name' => $name, 'color' => $color !== '' ? $color : '#c0392b', 'dest' => $dest);
			return;
		}
		if ($color === '' || $dest === '') {
			$this->error = 'dest';
			$this->sticky = array('which' => 'label', 'name' => $name, 'color' => $color !== '' ? $color : '#c0392b', 'dest' => $dest);
			return;
		}
		$area = isset($_POST['area']) ? (int) $_POST['area'] : 0;
		if (!$this->area($area)) {
			$this->error = 'area';
			return;
		}
		$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
		if ($id > 0) {
			$this->FreePBX->Database->prepare('UPDATE colorcal_label SET name = ?, color = ?, dest = ? WHERE id = ? AND area_id = ?')
				->execute(array($name, $color, $dest, $id, $area));
		} else {
			$this->FreePBX->Database->prepare('INSERT INTO colorcal_label (name, color, dest, area_id) VALUES (?, ?, ?, ?)')
				->execute(array($name, $color, $dest, $area));
		}
		$this->markReload();
		$this->redirect($month, '', $name);
	}

	private function postedDest($i) {
		$i = (int) $i;
		$catKey = 'goto' . $i;
		if (!isset($_POST[$catKey])) {
			return '';
		}
		$cat = (string) $_POST[$catKey];
		if (!preg_match('/^[A-Za-z0-9_&.-]+$/', $cat)) {
			return '';
		}
		$field = $cat . $i;
		if (isset($_POST[$field])) {
			$dest = $this->cleanDest($_POST[$field]);
			if ($dest !== '') {
				return $dest;
			}
		}
		return $this->cleanDest($cat);
	}

	private function saveEvent($month) {
		$labelId = isset($_POST['label_id']) ? (int) $_POST['label_id'] : 0;
		$area = isset($_POST['area']) ? (int) $_POST['area'] : 0;
		$label = $this->label($labelId);
		if (!$label || (int) $label['area_id'] !== $area) {
			$this->redirect($month, 'label');
		}
		$title = $this->cleanName(isset($_POST['title']) ? $_POST['title'] : '');
		$allday = !empty($_POST['allday']) ? 1 : 0;
		$yearly = !empty($_POST['yearly']) ? 1 : 0;
		$startDate = $this->cleanDate(isset($_POST['start_date']) ? $_POST['start_date'] : '');
		$endDate = $this->cleanDate(isset($_POST['end_date']) ? $_POST['end_date'] : '');
		if ($startDate === '' || ($endDate === '' && empty($_POST['custom']))) {
			$this->redirect($month, 'dates');
		}
		$rule = 'date';
		$nth = 0;
		$weekday = 0;
		if (!empty($_POST['custom'])) {
			$kind = isset($_POST['custom_kind']) ? (string) $_POST['custom_kind'] : 'nth';
			$year = $startDate !== '' ? (int) substr($startDate, 0, 4) : (int) date('Y');
			if ($kind === 'easter' || $kind === 'goodfriday') {
				$rule = $kind;
				$day = $this->holidayDate($rule, $year);
				$startDate = $day->format('Y-m-d');
				$endDate = $startDate;
			} else {
			$rule = 'nth';
			$nth = isset($_POST['nth']) ? (int) $_POST['nth'] : 0;
			$weekday = isset($_POST['weekday']) ? (int) $_POST['weekday'] : -1;
			$ruleMonth = isset($_POST['rule_month']) ? (int) $_POST['rule_month'] : 0;
			if (!in_array($nth, array(1, 2, 3, 4, 5, -1), true) || $weekday < 0 || $weekday > 6 || $ruleMonth < 1 || $ruleMonth > 12) {
				$this->redirect($month, 'dates');
			}
			$year = $startDate !== '' ? (int) substr($startDate, 0, 4) : (int) date('Y');
			$dom = $this->nthDay($year, $ruleMonth, $nth, $weekday);
			if ($dom < 1) {
				$dom = 1;
			}
			$startDate = sprintf('%04d-%02d-%02d', $year, $ruleMonth, $dom);
			$endDate = $startDate;
			}
		}
		if ($allday) {
			if ($endDate < $startDate) {
				$this->redirect($month, 'dates');
			}
			$startAt = $startDate . ' 00:00:00';
			$end = \DateTime::createFromFormat('Y-m-d', $endDate);
			$end->modify('+1 day');
			$endAt = $end->format('Y-m-d') . ' 00:00:00';
		} else {
			$startTime = $this->cleanTime(isset($_POST['start_time']) ? $_POST['start_time'] : '');
			$endTime = $this->cleanTime(isset($_POST['end_time']) ? $_POST['end_time'] : '');
			if ($startTime === '' || $endTime === '') {
				$this->redirect($month, 'dates');
			}
			$startAt = $startDate . ' ' . $startTime . ':00';
			$endAt = $endDate . ' ' . $endTime . ':00';
			if ($endAt <= $startAt) {
				$this->redirect($month, 'dates');
			}
		}
		$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
		$candidate = array(
			'id' => $id,
			'start_at' => $startAt,
			'end_at' => $endAt,
			'allday' => $allday,
			'yearly' => $yearly,
			'rule' => $rule,
			'nth' => $nth,
			'weekday' => $weekday,
		);
		if ($this->eventOverlaps($area, $candidate)) {
			$this->redirect($month, 'overlap');
		}
		if ($this->dayTooFull($area, $candidate)) {
			$this->redirect($month, 'full');
		}
		if ($id > 0) {
			$this->FreePBX->Database->prepare(
				'UPDATE colorcal_event SET label_id = ?, title = ?, start_at = ?, end_at = ?, allday = ?, yearly = ?, rule = ?, nth = ?, weekday = ? WHERE id = ?'
			)->execute(array($labelId, $title, $startAt, $endAt, $allday, $yearly, $rule, $nth, $weekday, $id));
		} else {
			$this->FreePBX->Database->prepare(
				'INSERT INTO colorcal_event (label_id, title, start_at, end_at, allday, yearly, rule, nth, weekday) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
			)->execute(array($labelId, $title, $startAt, $endAt, $allday, $yearly, $rule, $nth, $weekday));
		}
		$this->markReload();
		$this->redirect($month, '');
	}

	private function eventOverlaps($areaId, array $candidate) {
		foreach ($this->events($areaId) as $other) {
			if ((int) $candidate['id'] > 0 && (int) $other['id'] === (int) $candidate['id']) {
				continue;
			}
			$years = array_merge($this->spanYears($candidate), $this->spanYears($other));
			if ($this->spansOverlap($this->intervalsInYears($candidate, $years), $this->intervalsInYears($other, $years))) {
				return true;
			}
		}
		return false;
	}

	private function spanYears(array $event) {
		$now = (int) date('Y');
		if (!empty($event['yearly']) || $this->isNth($event) || $this->isHoliday($event)) {
			$years = array();
			for ($year = $now - 1; $year <= $now + 8; $year++) {
				$years[] = $year;
			}
			return $years;
		}
		$start = new \DateTime($event['start_at']);
		$end = new \DateTime($event['end_at']);
		$years = array((int) $start->format('Y'));
		$endYear = (int) $end->format('Y');
		if ($endYear !== $years[0]) {
			$years[] = $endYear;
		}
		return $years;
	}

	private function intervalsInYears(array $event, array $years) {
		$spans = array();
		$seen = array();
		foreach ($years as $year) {
			foreach ($this->intervalsForYear($event, (int) $year) as $span) {
				$key = $span[0]->format('YmdHis') . '-' . $span[1]->format('YmdHis');
				if (isset($seen[$key])) {
					continue;
				}
				$seen[$key] = true;
				$spans[] = $span;
			}
		}
		return $spans;
	}

	private function dayTooFull($areaId, array $candidate) {
		$others = array();
		foreach ($this->events($areaId) as $other) {
			if ((int) $candidate['id'] > 0 && (int) $other['id'] === (int) $candidate['id']) {
				continue;
			}
			$others[] = $other;
		}
		foreach ($this->coveredDays($candidate) as $iso) {
			$count = 0;
			foreach ($others as $other) {
				if ($this->coversDay($other, $iso)) {
					$count++;
				}
			}
			if ($count >= 2) {
				return true;
			}
		}
		return false;
	}

	private function coveredDays(array $event) {
		$days = array();
		foreach ($this->intervalsInYears($event, $this->spanYears($event)) as $span) {
			$cursor = clone $span[0];
			$cursor->setTime(0, 0, 0);
			while ($cursor < $span[1]) {
				$days[$cursor->format('Y-m-d')] = true;
				$cursor->modify('+1 day');
			}
		}
		return array_keys($days);
	}

	private function spansOverlap(array $left, array $right) {
		foreach ($left as $a) {
			foreach ($right as $b) {
				if ($a[0] < $b[1] && $b[0] < $a[1]) {
					return true;
				}
			}
		}
		return false;
	}

	private function writeDialplan(&$ext) {
		$areas = $this->areas();
		foreach ($areas as $area) {
			$this->writeAreaDialplan($ext, $area);
		}
		if ($areas) {
			$ext->add('colorcal-check', 's', '', new \ext_goto('colorcal-' . (int) $areas[0]['id'] . ',s,1'));
			return;
		}
		$ext->add('colorcal-check', 's', '', new \ext_noop('Color Calendar'));
		$ext->add('colorcal-check', 's', '', new \ext_hangup());
	}

	private function writeAreaDialplan(&$ext, array $area) {
		$context = 'colorcal-' . (int) $area['id'];
		$ext->add($context, 's', '', new \ext_noop('Color Calendar ' . $this->safeDial($area['name'])));
		$zone = $this->timeZoneOf($area);
		$ext->add($context, 's', '', $this->stampSet('COLORCAL_MD', '%m%d%H%M', $zone));
		$ext->add($context, 's', '', $this->stampSet('COLORCAL_FULL', '%Y%m%d%H%M', $zone));
		$ext->add($context, 's', '', $this->stampSet('COLORCAL_Y', '%Y', $zone));
		$ext->add($context, 's', '', $this->stampSet('COLORCAL_M', '%m', $zone));
		$ext->add($context, 's', '', $this->stampSet('COLORCAL_D', '%d', $zone));
		$ext->add($context, 's', '', $this->stampSet('COLORCAL_W', '%w', $zone));
		$ext->add($context, 's', '', $this->stampSet('COLORCAL_HM', '%H%M', $zone));
		foreach ($this->eventsForDialplan((int) $area['id']) as $event) {
			$expr = $this->matchExpression($event);
			$dest = $this->cleanDest($event['dest']);
			if ($expr === '' || $dest === '') {
				continue;
			}
			$ext->add($context, 's', '', new \ext_gotoif($expr, $dest));
		}
		$default = $this->cleanDest($area['default_dest']);
		if ($default !== '') {
			$ext->add($context, 's', '', new \ext_goto($default));
			return;
		}
		$ext->add($context, 's', '', new \ext_hangup());
	}

	private function eventsForDialplan($areaId = 0) {
		$events = $this->events($areaId);
		$mod = $this;
		usort($events, function ($a, $b) use ($mod) {
			return $mod->byShortest($a, $b);
		});
		return $events;
	}

	public function byShortest($a, $b) {
		$left = $this->durationSeconds($a);
		$right = $this->durationSeconds($b);
		if ($left === $right) {
			return (int) $a['id'] - (int) $b['id'];
		}
		return $left < $right ? -1 : 1;
	}

	private function durationSeconds(array $event) {
		if ($this->isNth($event) || $this->isHoliday($event)) {
			if (!empty($event['allday'])) {
				return 86400;
			}
			$start = new \DateTime($event['start_at']);
			$end = new \DateTime($event['end_at']);
			$seconds = (($end->format('H') * 60) + $end->format('i')) - (($start->format('H') * 60) + $start->format('i'));
			if ($end->format('Hi') === '2359') {
				$seconds += 1;
			}
			return $seconds > 0 ? $seconds * 60 : 86400;
		}
		$start = new \DateTime($event['start_at']);
		$end = new \DateTime($event['end_at']);
		$seconds = $end->getTimestamp() - $start->getTimestamp();
		if (empty($event['allday']) && $end->format('Hi') === '2359') {
			$seconds += 60;
		}
		if ($seconds <= 0 && !empty($event['yearly'])) {
			$seconds += 365 * 24 * 3600;
		}
		return $seconds;
	}

	private function coverEnd(\DateTime $end) {
		$close = clone $end;
		if ($close->format('Hi') === '2359') {
			$close->modify('+1 minute');
		}
		return $close;
	}

	private function endCompare($endStamp) {
		if (substr((string) $endStamp, -4) === '2359') {
			return '<=';
		}
		return '<';
	}

	private function endReached($stamp, $endStamp) {
		if (substr((string) $endStamp, -4) === '2359') {
			return $stamp <= $endStamp;
		}
		return $stamp < $endStamp;
	}

	private function matchExpression(array $event) {
		if ($this->isHoliday($event)) {
			return $this->holidayMatchExpression($event);
		}
		if ($this->isNth($event)) {
			return $this->nthMatchExpression($event);
		}
		$start = new \DateTime($event['start_at']);
		$end = new \DateTime($event['end_at']);
		if (!empty($event['yearly'])) {
			$stamp = '${COLORCAL_MD}';
			$a = $start->format('mdHi');
			$b = $end->format('mdHi');
			if ($a === $b && substr($b, -4) !== '2359') {
				return '';
			}
			$op = $this->endCompare($b);
			if ($a < $b || ($a === $b && substr($b, -4) === '2359')) {
				return '$["' . $stamp . '" >= "' . $a . '" & "' . $stamp . '" ' . $op . ' "' . $b . '"]';
			}
			return '$["' . $stamp . '" >= "' . $a . '" | "' . $stamp . '" ' . $op . ' "' . $b . '"]';
		}
		$stamp = '${COLORCAL_FULL}';
		$a = $start->format('YmdHi');
		$b = $end->format('YmdHi');
		if ($a > $b || ($a === $b && substr($b, -4) !== '2359')) {
			return '';
		}
		return '$["' . $stamp . '" >= "' . $a . '" & "' . $stamp . '" ' . $this->endCompare($b) . ' "' . $b . '"]';
	}

	private function coversMoment(\DateTime $moment, array $event) {
		if ($this->isNth($event) || $this->isHoliday($event)) {
			$wall = new \DateTime($moment->format('Y-m-d H:i:s'));
			foreach ($this->intervalsForYear($event, (int) $wall->format('Y')) as $span) {
				if ($wall >= $span[0] && $wall < $span[1]) {
					return true;
				}
			}
			return false;
		}
		$start = new \DateTime($event['start_at']);
		$end = new \DateTime($event['end_at']);
		if (!empty($event['yearly'])) {
			$now = $moment->format('mdHi');
			$a = $start->format('mdHi');
			$b = $end->format('mdHi');
			if ($a === $b && substr($b, -4) !== '2359') {
				return false;
			}
			if ($a < $b || ($a === $b && substr($b, -4) === '2359')) {
				return $now >= $a && $this->endReached($now, $b);
			}
			return $now >= $a || $this->endReached($now, $b);
		}
		$key = $moment->format('YmdHi');
		$b = $end->format('YmdHi');
		return $key >= $start->format('YmdHi') && $this->endReached($key, $b);
	}

	private function intervalsForYear(array $event, $year) {
		if ($this->isHoliday($event)) {
			return $this->holidayIntervals($event, $year);
		}
		if ($this->isNth($event)) {
			return $this->nthIntervals($event, $year);
		}
		$start = new \DateTime($event['start_at']);
		$end = new \DateTime($event['end_at']);
		if (empty($event['yearly'])) {
			return array(array($start, $this->coverEnd($end)));
		}
		$s = new \DateTime($year . $start->format('-m-d H:i:s'));
		$e = $this->coverEnd(new \DateTime($year . $end->format('-m-d H:i:s')));
		if ($e > $s) {
			return array(array($s, $e));
		}
		$eNext = $this->coverEnd(new \DateTime(($year + 1) . $end->format('-m-d H:i:s')));
		$sPrev = new \DateTime(($year - 1) . $start->format('-m-d H:i:s'));
		return array(array($s, $eNext), array($sPrev, $e));
	}

	private function eventRows() {
		return $this->rows('SELECT id, label_id, title, start_at, end_at, allday, yearly, rule, nth, weekday FROM colorcal_event ORDER BY id');
	}

	private function isNth(array $event) {
		return isset($event['rule']) && $event['rule'] === 'nth';
	}

	private function isHoliday(array $event) {
		return isset($event['rule']) && ($event['rule'] === 'easter' || $event['rule'] === 'goodfriday');
	}

	private function cleanRule($rule) {
		if ($rule === 'nth' || $rule === 'easter' || $rule === 'goodfriday') {
			return $rule;
		}
		return 'date';
	}

	private function holidayDate($rule, $year) {
		$easter = $this->easterSunday((int) $year);
		if ($rule === 'goodfriday') {
			$easter->modify('-2 days');
		}
		return $easter;
	}

	private function easterSunday($year) {
		$a = $year % 19;
		$b = (int) ($year / 100);
		$c = $year % 100;
		$d = (int) ($b / 4);
		$e = $b % 4;
		$f = (int) (($b + 8) / 25);
		$g = (int) (($b - $f + 1) / 3);
		$h = (19 * $a + $b - $d - $g + 15) % 30;
		$i = (int) ($c / 4);
		$k = $c % 4;
		$l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
		$m = (int) (($a + 11 * $h + 22 * $l) / 451);
		$month = (int) (($h + $l - 7 * $m + 114) / 31);
		$day = (($h + $l - 7 * $m + 114) % 31) + 1;
		return new \DateTime(sprintf('%04d-%02d-%02d', $year, $month, $day));
	}

	private function holidayIntervals(array $event, $year) {
		$start = new \DateTime($event['start_at']);
		$useYear = empty($event['yearly']) ? (int) $start->format('Y') : (int) $year;
		if (empty($event['yearly']) && $useYear !== (int) $year) {
			return array();
		}
		$day = $this->holidayDate($event['rule'], $useYear);
		if (!empty($event['allday'])) {
			$open = new \DateTime($day->format('Y-m-d') . ' 00:00:00');
			$close = clone $open;
			$close->modify('+1 day');
			return array(array($open, $close));
		}
		$end = new \DateTime($event['end_at']);
		$open = new \DateTime($day->format('Y-m-d') . ' ' . $start->format('H:i:s'));
		$close = $this->coverEnd(new \DateTime($day->format('Y-m-d') . ' ' . $end->format('H:i:s')));
		if ($close <= $open) {
			return array();
		}
		return array(array($open, $close));
	}

	private function holidayMatchExpression(array $event) {
		$start = new \DateTime($event['start_at']);
		$years = array();
		if (empty($event['yearly'])) {
			$years[] = (int) $start->format('Y');
		} else {
			$from = (int) date('Y') - 1;
			$to = $from + 40;
			for ($year = $from; $year <= $to; $year++) {
				$years[] = $year;
			}
		}
		$parts = array();
		foreach ($years as $year) {
			$parts[] = '"${COLORCAL_Y}${COLORCAL_M}${COLORCAL_D}" = "' . $this->holidayDate($event['rule'], $year)->format('Ymd') . '"';
		}
		if (!$parts) {
			return '';
		}
		$expr = count($parts) === 1 ? $parts[0] : '(' . implode(' | ', $parts) . ')';
		if (empty($event['allday'])) {
			$end = new \DateTime($event['end_at']);
			$fromTime = $start->format('Hi');
			$toTime = $end->format('Hi');
			if ($fromTime > $toTime || ($fromTime === $toTime && $toTime !== '2359')) {
				return '';
			}
			$expr .= ' & "${COLORCAL_HM}" >= "' . $fromTime . '" & "${COLORCAL_HM}" ' . $this->endCompare($toTime) . ' "' . $toTime . '"';
		}
		return '$[' . $expr . ']';
	}

	private function nthDay($year, $month, $nth, $weekday) {
		$first = \DateTime::createFromFormat('Y-n-j', (int) $year . '-' . (int) $month . '-1');
		if (!$first) {
			return 0;
		}
		$dim = (int) $first->format('t');
		$firstWeekday = (int) $first->format('w');
		$day = 1 + (((int) $weekday - $firstWeekday + 7) % 7);
		if ((int) $nth === -1) {
			while ($day + 7 <= $dim) {
				$day += 7;
			}
			return $day;
		}
		if ((int) $nth < 1 || (int) $nth > 5) {
			return 0;
		}
		$day += 7 * ((int) $nth - 1);
		if ($day > $dim) {
			return 0;
		}
		return $day;
	}

	private function nthIntervals(array $event, $year) {
		$start = new \DateTime($event['start_at']);
		$month = (int) $start->format('n');
		$useYear = empty($event['yearly']) ? (int) $start->format('Y') : (int) $year;
		if (empty($event['yearly']) && $useYear !== (int) $year) {
			return array();
		}
		$dom = $this->nthDay($useYear, $month, (int) $event['nth'], (int) $event['weekday']);
		if ($dom < 1) {
			return array();
		}
		if (!empty($event['allday'])) {
			$open = new \DateTime(sprintf('%04d-%02d-%02d 00:00:00', $useYear, $month, $dom));
			$close = clone $open;
			$close->modify('+1 day');
			return array(array($open, $close));
		}
		$end = new \DateTime($event['end_at']);
		$open = new \DateTime(sprintf('%04d-%02d-%02d %s', $useYear, $month, $dom, $start->format('H:i:s')));
		$close = $this->coverEnd(new \DateTime(sprintf('%04d-%02d-%02d %s', $useYear, $month, $dom, $end->format('H:i:s'))));
		if ($close <= $open) {
			return array();
		}
		return array(array($open, $close));
	}

	private function nthMatchExpression(array $event) {
		$start = new \DateTime($event['start_at']);
		$nth = (int) $event['nth'];
		$weekday = (int) $event['weekday'];
		if ($weekday < 0 || $weekday > 6) {
			return '';
		}
		$parts = array(
			'"${COLORCAL_M}" = "' . $start->format('m') . '"',
			'"${COLORCAL_W}" = "' . $weekday . '"',
		);
		if (empty($event['yearly'])) {
			$parts[] = '"${COLORCAL_Y}" = "' . $start->format('Y') . '"';
		}
		if ($nth === -1) {
			$last = $this->lastDayExpr((int) $start->format('n'));
			if ($last === '') {
				return '';
			}
			$parts[] = $last;
		} elseif ($nth >= 1 && $nth <= 5) {
			$lo = 1 + (($nth - 1) * 7);
			$hi = min(31, $lo + 6);
			$parts[] = '"${COLORCAL_D}" >= "' . sprintf('%02d', $lo) . '"';
			$parts[] = '"${COLORCAL_D}" <= "' . sprintf('%02d', $hi) . '"';
		} else {
			return '';
		}
		if (empty($event['allday'])) {
			$end = new \DateTime($event['end_at']);
			$from = $start->format('Hi');
			$to = $end->format('Hi');
			if ($from > $to || ($from === $to && $to !== '2359')) {
				return '';
			}
			$parts[] = '"${COLORCAL_HM}" >= "' . $from . '"';
			$parts[] = '"${COLORCAL_HM}" ' . $this->endCompare($to) . ' "' . $to . '"';
		}
		return '$[' . implode(' & ', $parts) . ']';
	}

	private function lastDayExpr($month) {
		$days = array(1 => 31, 2 => 28, 3 => 31, 4 => 30, 5 => 31, 6 => 30, 7 => 31, 8 => 31, 9 => 30, 10 => 31, 11 => 30, 12 => 31);
		if (!isset($days[$month])) {
			return '';
		}
		if ($month === 2) {
			return '(("${COLORCAL_D}" >= "22" & "${COLORCAL_D}" <= "28" & ${COLORCAL_Y} % 4 != 0) | ("${COLORCAL_D}" >= "23" & "${COLORCAL_D}" <= "29" & ${COLORCAL_Y} % 4 = 0))';
		}
		$dim = $days[$month];
		$lo = $dim - 6;
		return '"${COLORCAL_D}" >= "' . sprintf('%02d', $lo) . '" & "${COLORCAL_D}" <= "' . sprintf('%02d', $dim) . '"';
	}

	private function nthName($nth) {
		$names = array(1 => '1st', 2 => '2nd', 3 => '3rd', 4 => '4th', 5 => '5th', -1 => 'Last');
		return isset($names[$nth]) ? $names[$nth] : '';
	}

	private function weekdayName($weekday) {
		$names = array('Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday');
		return isset($names[$weekday]) ? $names[$weekday] : '';
	}

	private function rows($sql, array $params = array()) {
		$sth = $this->FreePBX->Database->prepare($sql);
		$sth->execute($params);
		return $sth->fetchAll(\PDO::FETCH_ASSOC);
	}

	private function getSetting($keyword) {
		$rows = $this->rows('SELECT value FROM colorcal_setting WHERE keyword = ?', array($keyword));
		return isset($rows[0]['value']) ? $rows[0]['value'] : '';
	}

	private function setSetting($keyword, $value) {
		$this->FreePBX->Database->prepare('REPLACE INTO colorcal_setting (keyword, value) VALUES (?, ?)')
			->execute(array($keyword, $value));
	}

	private function markReload() {
		if (function_exists('needreload')) {
			needreload();
		}
	}

	private function redirect($month, $err, $saved = '', $area = null) {
		if ($area === null) {
			$area = isset($_POST['area']) ? (int) $_POST['area'] : 0;
		}
		$url = 'config.php?display=colorcal&month=' . rawurlencode($month);
		if ((int) $area > 0) {
			$url .= '&area=' . (int) $area;
		}
		if ($err === '') {
			$url .= '&saved=' . rawurlencode($saved === '' ? '1' : $saved);
		} else {
			$url .= '&err=' . rawurlencode($err);
		}
		$action = isset($_POST['action']) ? (string) $_POST['action'] : '';
		$focus = '';
		if ($action === 'save-event' || $action === 'delete-event') {
			$focus = 'cal';
		} elseif ($action === 'save-label' || $action === 'delete-label') {
			$focus = 'colors';
		} elseif ($action === 'save-default') {
			$focus = 'default';
		} elseif ($action === 'rename-area') {
			$focus = 'name';
		} elseif ($action === 'save-timezone') {
			$focus = 'zone';
		}
		if ($focus !== '') {
			$url .= '&focus=' . $focus;
		}
		$anchors = array(
			'cal' => 'colorcal-calendar',
			'colors' => 'colorcal-colors',
			'default' => 'colorcal-default',
			'name' => 'colorcal-name',
			'zone' => 'colorcal-zone',
		);
		if (isset($anchors[$focus])) {
			$url .= '#' . $anchors[$focus];
		}
		header('Location: ' . $url);
		exit;
	}

	private function migrateAreas() {
		$db = $this->FreePBX->Database;
		$db->query('CREATE TABLE IF NOT EXISTS colorcal_area (
			id INT NOT NULL AUTO_INCREMENT,
			name VARCHAR(40) NOT NULL,
			default_dest VARCHAR(190) NOT NULL DEFAULT \'\',
			timezone VARCHAR(64) NOT NULL DEFAULT \'\',
			PRIMARY KEY (id)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
		if (!$this->columnExists('colorcal_area', 'timezone')) {
			$db->query('ALTER TABLE colorcal_area ADD timezone VARCHAR(64) NOT NULL DEFAULT \'\'');
		}
		if (!$this->columnExists('colorcal_label', 'area_id')) {
			$db->query('ALTER TABLE colorcal_label ADD area_id INT NOT NULL DEFAULT 0');
			$db->query('ALTER TABLE colorcal_label ADD KEY area_id (area_id)');
		}
		$loose = $this->rows('SELECT id FROM colorcal_label WHERE area_id = 0 LIMIT 1');
		$oldDest = $this->getSetting('default_dest');
		$areas = $this->areas();
		if (!$areas && ($loose || $oldDest !== '')) {
			$db->prepare('INSERT INTO colorcal_area (name, default_dest) VALUES (?, ?)')
				->execute(array('Main', $this->cleanDest($oldDest) ? $oldDest : ''));
			$areas = $this->areas();
		}
		if ($areas && $loose) {
			$db->prepare('UPDATE colorcal_label SET area_id = ? WHERE area_id = 0')
				->execute(array((int) $areas[0]['id']));
		}
		$this->migrateRules();
	}

	private function migrateRules() {
		$db = $this->FreePBX->Database;
		if (!$this->columnExists('colorcal_event', 'rule')) {
			$db->query('ALTER TABLE colorcal_event ADD rule VARCHAR(16) NOT NULL DEFAULT \'date\'');
		} else {
			$db->query('ALTER TABLE colorcal_event MODIFY rule VARCHAR(16) NOT NULL DEFAULT \'date\'');
		}
		if (!$this->columnExists('colorcal_event', 'nth')) {
			$db->query('ALTER TABLE colorcal_event ADD nth TINYINT NOT NULL DEFAULT 0');
		}
		if (!$this->columnExists('colorcal_event', 'weekday')) {
			$db->query('ALTER TABLE colorcal_event ADD weekday TINYINT NOT NULL DEFAULT 0');
		}
	}

	private function columnExists($table, $column) {
		try {
			$rows = $this->FreePBX->Database->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(\PDO::FETCH_ASSOC);
		} catch (\Exception $e) {
			return false;
		}
		foreach ($rows as $row) {
			if (isset($row['Field']) && $row['Field'] === $column) {
				return true;
			}
		}
		return false;
	}

	private function timeZoneOf(array $area) {
		$zone = isset($area['timezone']) ? trim((string) $area['timezone']) : '';
		if ($zone === '' || !preg_match('/^[A-Za-z0-9_\/+\-]+$/', $zone)) {
			return '';
		}
		try {
			new \DateTimeZone($zone);
		} catch (\Exception $e) {
			return '';
		}
		return $zone;
	}

	private function stampSet($name, $format, $zone) {
		if ($zone === '') {
			return new \ext_set($name, '${STRFTIME(${EPOCH},,' . $format . ')}');
		}
		return new \ext_set($name, '${STRFTIME(${EPOCH},' . $zone . ',' . $format . ')}');
	}

	private function safeDial($text) {
		$text = preg_replace('/[^A-Za-z0-9 ._-]/', '', (string) $text);
		return trim($text);
	}

	private function cleanMonth($month) {
		if (is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month)) {
			return $month;
		}
		return date('Y-m');
	}

	private function cleanName($name) {
		$name = trim(preg_replace('/\s+/', ' ', (string) $name));
		if ($name === '') {
			return '';
		}
		if (function_exists('mb_substr')) {
			return mb_substr($name, 0, 40);
		}
		return substr($name, 0, 40);
	}

	private function cleanColor($color) {
		$color = trim((string) $color);
		if ($color !== '' && $color[0] !== '#') {
			$color = '#' . $color;
		}
		if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
			return '';
		}
		return strtolower($color);
	}

	private function cleanDest($dest) {
		$dest = trim((string) $dest);
		if (!preg_match('/^[A-Za-z0-9_*#.-]+(,[A-Za-z0-9_*#.-]+){2}$/', $dest)) {
			return '';
		}
		if (strpos($dest, 'colorcal-') === 0) {
			return '';
		}
		return $dest;
	}

	private function cleanDate($value) {
		$value = trim((string) $value);
		$dt = \DateTime::createFromFormat('Y-m-d', $value);
		if (!$dt || $dt->format('Y-m-d') !== $value) {
			return '';
		}
		return $value;
	}

	private function cleanTime($value) {
		$value = trim((string) $value);
		if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $value)) {
			$value = substr($value, 0, 5);
		}
		if (!preg_match('/^\d{2}:\d{2}$/', $value)) {
			return '';
		}
		$dt = \DateTime::createFromFormat('H:i', $value);
		if (!$dt || $dt->format('H:i') !== $value) {
			return '';
		}
		return $value;
	}
}
