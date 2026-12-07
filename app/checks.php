<?php
/**
 * What in the current tree looks like a mistake, for the people who can put it right.
 *
 * YooperGEDView: a fork of phpGedView
 * Copyright (C) 2026  YooperGEDView contributors.
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 59 Temple Place, Suite 330, Boston, MA  02111-1307  USA
 */

define('PGV_SCRIPT_NAME', 'checks.php');
require './config.php';

// YooperGEDView: who may ask for this page is decided before it runs, from the table of what each page needs
// (YooperGEDView\Http\Access, called at the end of session.php).  The page had a check of its own here.

// Longer lists are cut off: a tree with a thousand people of unknown birth does not need a thousand rows
define('PGV_CHECKS_SHOWN', 200);

$checks_findings=array();
foreach ((new \YooperGEDView\Checks\ConsistencyChecks(PGV_DB::getPDO(), $TBLPREFIX))->find((int)PGV_GED_ID, (int)server_jd()) as $checks_finding) {
	$checks_findings[$checks_finding->check][]=$checks_finding;
}

// A record as a link under its name.  Whoever may not see the record is shown nothing of it, here as anywhere.
$checks_record=function ($id) {
	$record=GedcomRecord::getInstance($id);
	if (!$record || !$record->canDisplayDetails()) {
		return null;
	}
	return '<a href="'.encode_url($record->getLinkUrl()).'">'.PrintReady($record->getFullName()).'</a> ('.htmlspecialchars($id, ENT_QUOTES, 'UTF-8').')';
};

print_header($pgv_lang["checks"]);

echo '<div class="center"><h2>', $pgv_lang["checks"], '</h2>';
echo '<p class="width60 center">', $pgv_lang["checks_about"], '</p>';
if (!$checks_findings) {
	echo '<p><b>', $pgv_lang["checks_none"], '</b></p>';
}
foreach ($checks_findings as $checks_check=>$checks_of_one) {
	$checks_rows=array();
	foreach ($checks_of_one as $checks_finding) {
		$checks_link=$checks_record($checks_finding->record);
		if ($checks_link===null) {
			continue;
		}
		if ($checks_check=='future_event') {
			// The other thing is the kind of event, not a record
			$checks_other=isset($factarray[$checks_finding->other]) ? $factarray[$checks_finding->other] : htmlspecialchars($checks_finding->other, ENT_QUOTES, 'UTF-8');
		} else {
			$checks_other=$checks_finding->other==='' ? '' : (string)$checks_record($checks_finding->other);
		}
		$checks_rows[]='<tr><td class="optionbox">'.$checks_link.'</td><td class="optionbox">'.str_replace(array('#N#', '#OTHER#'), array((string)$checks_finding->number, $checks_other), $pgv_lang["check_".$checks_check."_detail"]).'</td></tr>';
	}
	if (!$checks_rows) {
		continue;
	}
	echo '<table class="facts_table center width60 ', $TEXT_DIRECTION, '">';
	echo '<tr><td class="topbottombar" colspan="2">', $pgv_lang["check_".$checks_check], ' (', count($checks_rows), ')</td></tr>';
	echo implode('', array_slice($checks_rows, 0, PGV_CHECKS_SHOWN));
	if (count($checks_rows)>PGV_CHECKS_SHOWN) {
		echo '<tr><td class="optionbox" colspan="2">', str_replace('#N#', (string)(count($checks_rows)-PGV_CHECKS_SHOWN), $pgv_lang["checks_more"]), '</td></tr>';
	}
	echo '</table><br />';
}
echo '</div>';

print_footer();
