<?php
/**
 * The button in the corner of every page that lets a signed-in user say what does not work, in one box and
 * with one button.  Printed by print_footer() when the site has turned it on (SiteChoices); sent by
 * js/problem_report.js to problem.php.  It is shown by that script, so without scripts there is no button.
 *
 * What the contact writes back is shown here too: a reply to a report is a message like any other, and stays
 * among the user's messages, but the user who was told to click here is not sent elsewhere to read it.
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

if (!defined('PGV_PHPGEDVIEW')) {
	header('HTTP/1.0 403 Forbidden');
	exit;
}

global $pgv_lang, $PROBLEM_REPORT_NAME, $PROBLEM_REPORT_PICTURE;

require_once PGV_ROOT.'includes/functions/functions_problem_report.php';
$problem_report_answers=problem_report_answers();

// Everything here is text until it is escaped: the name and the picture are the administrator's words.
$problem_report_text=function ($text) use ($PROBLEM_REPORT_NAME) {
	return htmlspecialchars(str_replace('#NAME#', (string)$PROBLEM_REPORT_NAME, (string)$text), ENT_QUOTES, 'UTF-8');
};
$problem_report_named=$PROBLEM_REPORT_NAME!=='' ? '_named' : '';
// The picture comes from problem.php, wherever among the site's files it is kept: every signed-in user gets it
// there.  A picture that is not there is left out, and the button is whole without it.
$problem_report_file=problem_report_picture();
$problem_report_picture=$problem_report_file!==null ? '<img class="problem_report_picture" src="problem.php?action=picture&amp;v='.$problem_report_file['changed'].'" alt="" />' : '';

echo '<link rel="stylesheet" type="text/css" href="js/problem_report.css" />';
echo '<div id="problem_report" class="problem_report" style="display:none;"';
echo ' data-sending="', $problem_report_text($pgv_lang["problem_report_sending"]), '"';
echo ' data-thanks="', $problem_report_text($pgv_lang["problem_report_thanks"]), '"';
echo ' data-failed="', $problem_report_text($pgv_lang["problem_report_failed"]), '"';
echo ' data-empty="', $problem_report_text($pgv_lang["problem_report_empty"]), '">';
echo '<button type="button" id="problem_report_open" aria-expanded="false" aria-controls="problem_report_box"';
echo ' data-label="', $problem_report_text($pgv_lang["problem_report_open"]), '"';
if ($problem_report_answers) {
	echo ' class="problem_report_open problem_report_answered">', $problem_report_picture, '<span>', $problem_report_text($pgv_lang["problem_report_answered".$problem_report_named]), '</span></button>';
} else {
	echo ' class="problem_report_open">', $problem_report_picture, '<span>', $problem_report_text($pgv_lang["problem_report_open"]), '</span></button>';
}
echo '<div id="problem_report_box" class="problem_report_box" role="dialog" aria-labelledby="problem_report_title" style="display:none;">';
echo '<div class="problem_report_head">', $problem_report_picture;
echo '<span id="problem_report_title">', $problem_report_text($pgv_lang["problem_report_title".$problem_report_named]), '</span>';
echo '<button type="button" id="problem_report_close" class="problem_report_close" title="', $problem_report_text($pgv_lang["problem_report_close"]), '" aria-label="', $problem_report_text($pgv_lang["problem_report_close"]), '">&times;</button></div>';
if ($problem_report_answers) {
	// The contact's words are text as well: shown as written, line by line, and never as HTML.
	echo '<div id="problem_report_answers" class="problem_report_answers" data-upto="', (int)end($problem_report_answers)->id, '">';
	echo '<p class="problem_report_answers_title">', $problem_report_text($pgv_lang["problem_report_answers".$problem_report_named]), '</p>';
	echo '<div class="problem_report_answers_list">';
	foreach ($problem_report_answers as $problem_report_answer) {
		echo '<div class="problem_report_answer">';
		if ($problem_report_answer->about!=='') {
			echo '<p class="problem_report_about">', $problem_report_text($pgv_lang["problem_report_about"]), ' ', htmlspecialchars($problem_report_answer->about, ENT_QUOTES, 'UTF-8'), '</p>';
		}
		echo '<p class="problem_report_words">', nl2br(htmlspecialchars($problem_report_answer->text, ENT_QUOTES, 'UTF-8')), '</p></div>';
	}
	echo '</div><button type="button" id="problem_report_seen" class="problem_report_seen">', $problem_report_text($pgv_lang["problem_report_seen"]), '</button></div>';
}
echo '<form id="problem_report_form" method="post" action="problem.php">';
echo '<label for="problem_report_text">', $problem_report_text($pgv_lang["problem_report_prompt"]), '</label>';
echo '<textarea id="problem_report_text" name="text" rows="5" cols="30" maxlength="', \YooperGEDView\Feedback\ProblemReport::LONGEST_TEXT, '"></textarea>';
echo '<input type="hidden" name="page" value="" />';
echo '<p id="problem_report_status" class="problem_report_status" role="status" aria-live="polite"></p>';
echo '<button type="submit" id="problem_report_send" class="problem_report_send">', $problem_report_text($pgv_lang["problem_report_send".$problem_report_named]), '</button>';
echo '</form></div></div>';
echo '<script type="text/javascript" src="js/problem_report.js"></script>';
