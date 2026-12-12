<?php
if (!defined('FREEPBX_IS_AUTH')) {
	die('No direct script access allowed');
}

function colorcal_destinations() {
	$destinations = array();
	foreach (\FreePBX::Colorcal()->areas() as $area) {
		$destinations[] = array(
			'destination' => 'colorcal-' . (int) $area['id'] . ',s,1',
			'description' => $area['name'],
			'category' => _('Color Calendar'),
			'id' => 'colorcal' . (int) $area['id'],
		);
	}
	return $destinations;
}

function colorcal_getdestinfo($dest) {
	if (!is_string($dest)) {
		return false;
	}
	if (preg_match('/^colorcal-(\d+),s,1$/', $dest, $match)) {
		$area = \FreePBX::Colorcal()->area((int) $match[1]);
		return array(
			'description' => $area ? $area['name'] : _('Color Calendar'),
			'edit_url' => 'config.php?display=colorcal&area=' . (int) $match[1],
		);
	}
	if (strpos($dest, 'colorcal-check,') === 0) {
		$areas = \FreePBX::Colorcal()->areas();
		$area = isset($areas[0]) ? $areas[0] : null;
		return array(
			'description' => $area ? $area['name'] : _('Color Calendar'),
			'edit_url' => $area ? 'config.php?display=colorcal&area=' . (int) $area['id'] : 'config.php?display=colorcal',
		);
	}
	return false;
}

function colorcal_getdest($exten) {
	$destinations = array('colorcal-check,s,1');
	foreach (\FreePBX::Colorcal()->areas() as $area) {
		$destinations[] = 'colorcal-' . (int) $area['id'] . ',s,1';
	}
	return $destinations;
}

function colorcal_check_destinations($dest = true) {
	return \FreePBX::Colorcal()->checkDestinations($dest);
}

function colorcal_change_destination($old, $new) {
	return \FreePBX::Colorcal()->changeDestination($old, $new);
}
