<?php
/**
 * What administrators did to the site, and who signed in or tried to.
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

define('PGV_SCRIPT_NAME', 'auditlog.php');
require './config.php';

// YooperGEDView: who may ask for this page is decided before it runs, from the table of what each page needs
// (YooperGEDView\Http\Access, called at the end of session.php).  The page had a check of its own here.

loadLangFile("pgv_admin, pgv_confighelp");

$audit_actions=(new \YooperGEDView\Log\AuditLogRepository(PGV_DB::getPDO(), $TBLPREFIX))->newest(200);
$audit_sign_ins=(new \YooperGEDView\Security\SignInAttemptRepository(PGV_DB::getPDO(), $TBLPREFIX))->newest(200);

print_header($pgv_lang["audit_log"]);

// Everything shown here was typed by someone, an address aside: all of it is escaped.
$audit_text=function ($text) {
	return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
};

echo '<div class="center"><h2>', $pgv_lang["audit_log"], '</h2><p>', $pgv_lang["audit_log_newest"], '</p>';
echo '<p><a href="admin.php">', $pgv_lang["lang_back_admin"], '</a></p>';

echo '<table class="facts_table center ', $TEXT_DIRECTION, '">';
echo '<tr><td class="topbottombar" colspan="4">', $pgv_lang["audit_log_actions"], '</td></tr>';
echo '<tr><td class="descriptionbox">', $pgv_lang["audit_log_when"], '</td><td class="descriptionbox">', $pgv_lang["audit_log_who"], '</td><td class="descriptionbox">', $pgv_lang["audit_log_from"], '</td><td class="descriptionbox">', $pgv_lang["audit_log_what"], '</td></tr>';
if (!$audit_actions) {
	echo '<tr><td class="optionbox" colspan="4">', $pgv_lang["audit_log_none"], '</td></tr>';
}
foreach ($audit_actions as $audit_entry) {
	echo '<tr><td class="optionbox">', date('Y-m-d H:i:s', $audit_entry['time']), '</td><td class="optionbox">', $audit_text($audit_entry['who']), '</td><td class="optionbox">', $audit_text($audit_entry['address']), '</td><td class="optionbox wrap">', $audit_text($audit_entry['what']), '</td></tr>';
}
echo '</table><br />';

echo '<table class="facts_table center ', $TEXT_DIRECTION, '">';
echo '<tr><td class="topbottombar" colspan="4">', $pgv_lang["audit_log_sign_ins"], '</td></tr>';
echo '<tr><td class="descriptionbox">', $pgv_lang["audit_log_when"], '</td><td class="descriptionbox">', $pgv_lang["audit_log_who"], '</td><td class="descriptionbox">', $pgv_lang["audit_log_from"], '</td><td class="descriptionbox">', $pgv_lang["audit_log_result"], '</td></tr>';
if (!$audit_sign_ins) {
	echo '<tr><td class="optionbox" colspan="4">', $pgv_lang["audit_log_none"], '</td></tr>';
}
foreach ($audit_sign_ins as $audit_entry) {
	echo '<tr><td class="optionbox">', date('Y-m-d H:i:s', $audit_entry['time']), '</td><td class="optionbox">', $audit_text($audit_entry['userName']), '</td><td class="optionbox">', $audit_text($audit_entry['address']), '</td><td class="optionbox">', $audit_entry['success'] ? $pgv_lang["audit_log_signed_in"] : '<span class="error">'.$pgv_lang["audit_log_refused"].'</span>', '</td></tr>';
}
echo '</table></div>';

print_footer();
