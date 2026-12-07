<?php
/**
 * What an administrator chooses for the whole site.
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

define('PGV_SCRIPT_NAME', 'siteconfig.php');
require './config.php';

// YooperGEDView: who may ask for this page is decided before it runs, from the table of what each page needs
// (YooperGEDView\Http\Access, called at the end of session.php).  The page had a check of its own here.

loadLangFile("pgv_admin, pgv_confighelp");

$site_choice_names=\YooperGEDView\Site\SiteChoices::names();
$site_choice_repository=new \YooperGEDView\Site\SiteChoicesRepository(PGV_DB::getPDO(), $TBLPREFIX);

// What the form shows: what is stored, or the defaults when that cannot be used.
try {
	$site_choice_values=$site_choice_repository->find()->toStored();
} catch (\YooperGEDView\Site\InvalidSiteChoices $ex) {
	$site_choice_values=\YooperGEDView\Site\SiteChoices::defaults()->toStored();
}

$site_choice_problem='';
if (was_sent_POST('action') && sent_POST('action')==='save') {
	// Only the choices are read from the form.  All are checked together; all are saved, or none.
	$site_choice_sent=array();
	foreach ($site_choice_names as $site_choice_name) {
		$site_choice_sent[$site_choice_name]=was_sent_POST($site_choice_name) && is_string(sent_POST($site_choice_name)) ? sent_POST($site_choice_name) : '';
	}
	try {
		$site_choice_repository->save(\YooperGEDView\Site\SiteChoices::fromStored($site_choice_sent));
		AddToAuditLog("Choices for the whole site updated");
		header("Location: siteconfig.php?saved=1");
		exit;
	} catch (\YooperGEDView\Site\InvalidSiteChoices $ex) {
		$site_choice_problem=$ex->getMessage();
		$site_choice_values=$site_choice_sent;
	}
}

print_header($pgv_lang["site_choices"]);

// What was typed is shown again when it is refused: all of it is escaped.
$site_choice_text=function ($text) {
	return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
};
$site_choice_yes_no=function ($name) use ($site_choice_values, $pgv_lang) {
	return '<select name="'.$name.'"><option value="1"'.($site_choice_values[$name]==='1' ? ' selected="selected"' : '').'>'.$pgv_lang["yes"].'</option><option value="0"'.($site_choice_values[$name]==='1' ? '' : ' selected="selected"').'>'.$pgv_lang["no"].'</option></select>';
};
$site_choice_rhythms=array('none'=>$pgv_lang["no_logs"], 'daily'=>$pgv_lang["daily"], 'weekly'=>$pgv_lang["weekly"], 'monthly'=>$pgv_lang["monthly"], 'yearly'=>$pgv_lang["yearly"]);

echo '<div class="center"><h2>', $pgv_lang["site_choices"], '</h2><p>', $pgv_lang["site_choices_intro"], '</p>';
echo '<p><a href="admin.php">', $pgv_lang["lang_back_admin"], '</a></p>';
if ($site_choice_problem!=='') {
	echo '<p class="error">', $pgv_lang["site_choices_not_saved"], ' ', $site_choice_text($site_choice_problem), '</p>';
} elseif ($PGV_CHOICES_PROBLEM!=='') {
	echo '<p class="error">', $pgv_lang["site_choices_broken"], ' ', $site_choice_text($PGV_CHOICES_PROBLEM), '</p>';
} elseif (was_sent_GET('saved')) {
	echo '<p>', $pgv_lang["site_choices_saved"], '</p>';
}

echo '<form method="post" action="siteconfig.php"><input type="hidden" name="action" value="save" />';
echo '<table class="facts_table center ', $TEXT_DIRECTION, '">';
echo '<tr><td class="topbottombar" colspan="2">', $pgv_lang["site_choices"], '</td></tr>';
echo '<tr><td class="descriptionbox wrap">', $pgv_lang["site_choice_themes"], '</td><td class="optionbox">', $site_choice_yes_no('ALLOW_USER_THEMES'), '</td></tr>';
echo '<tr><td class="descriptionbox wrap">', $pgv_lang["site_choice_switch_tree"], '</td><td class="optionbox">', $site_choice_yes_no('ALLOW_CHANGE_GEDCOM'), '</td></tr>';
echo '<tr><td class="descriptionbox wrap">', $pgv_lang["site_choice_session"], '</td><td class="optionbox"><input type="text" name="PGV_SESSION_TIME" size="6" maxlength="6" value="', $site_choice_text($site_choice_values['PGV_SESSION_TIME']), '" /></td></tr>';
echo '<tr><td class="descriptionbox wrap">', $pgv_lang["site_choice_log"], '</td><td class="optionbox"><select name="LOGFILE_CREATE">';
foreach ($site_choice_rhythms as $site_choice_rhythm=>$site_choice_label) {
	echo '<option value="', $site_choice_rhythm, '"', $site_choice_values['LOGFILE_CREATE']===$site_choice_rhythm ? ' selected="selected"' : '', '>', $site_choice_label, '</option>';
}
echo '</select></td></tr>';
echo '<tr><td class="descriptionbox wrap">', $pgv_lang["site_choice_store_messages"], '</td><td class="optionbox">', $site_choice_yes_no('PGV_STORE_MESSAGES'), '</td></tr>';
echo '<tr><td class="descriptionbox wrap">', $pgv_lang["site_choice_simple_mail"], '</td><td class="optionbox">', $site_choice_yes_no('PGV_SIMPLE_MAIL'), '</td></tr>';
echo '<tr><td class="descriptionbox wrap">', $pgv_lang["site_choice_sender"], '</td><td class="optionbox"><input type="text" name="PGV_SMTP_FROM_NAME" size="40" maxlength="100" value="', $site_choice_text($site_choice_values['PGV_SMTP_FROM_NAME']), '" /></td></tr>';
echo '<tr><td class="descriptionbox wrap">', $pgv_lang["site_choice_admin_two_step"], '</td><td class="optionbox">', $site_choice_yes_no('REQUIRE_ADMIN_TWO_STEP'), '</td></tr>';
echo '<tr><td class="descriptionbox wrap">', $pgv_lang["site_choice_problem_reports"], '</td><td class="optionbox">', $site_choice_yes_no('PROBLEM_REPORTS'), '</td></tr>';
echo '<tr><td class="descriptionbox wrap">', $pgv_lang["site_choice_problem_report_name"], '</td><td class="optionbox"><input type="text" name="PROBLEM_REPORT_NAME" size="40" maxlength="40" value="', $site_choice_text($site_choice_values['PROBLEM_REPORT_NAME']), '" /></td></tr>';
echo '<tr><td class="descriptionbox wrap">', $pgv_lang["site_choice_problem_report_picture"], '</td><td class="optionbox"><input type="text" name="PROBLEM_REPORT_PICTURE" size="40" maxlength="200" value="', $site_choice_text($site_choice_values['PROBLEM_REPORT_PICTURE']), '" /></td></tr>';
echo '<tr><td class="topbottombar" colspan="2"><input type="submit" value="', $pgv_lang["save"], '" /></td></tr>';
echo '</table></form></div>';

print_footer();
