<?php
/**
 * Takes a report of a problem from the button every page offers a signed-in user (includes/problem_report.php)
 * and passes it to the tree's contact for technical help as a message of the program: kept, mailed or both,
 * as that user has chosen for their messages.  Answers in plain text, for the script that sent the report.
 *
 * It also notes that the user has read the contact's answers the button showed them (action=seen), so that
 * they are shown once.  The answers themselves stay among the user's messages.  And it hands out the picture
 * on the button (action=picture), the one address here that is asked for and not sent to.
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

define('PGV_SCRIPT_NAME', 'problem.php');
require './config.php';

header('Content-Type: text/plain; charset=UTF-8');

// Who may use it: a signed-in user of a site that has turned the button on, and only by sending its form.
if (!$PROBLEM_REPORTS) {
	header('HTTP/1.0 404 Not Found');
	echo 'There is no such page.';
	exit;
}
if (!PGV_USER_ID) {
	header('HTTP/1.0 403 Forbidden');
	echo $pgv_lang["problem_report_failed"];
	exit;
}
// The picture on the button.  The site's choice names a file among the site's own; it is handed out here, to
// every signed-in user, because a file in the media folder is otherwise only for those who may see a record
// it belongs to, and this one belongs to none.
if (sent_GET('action')==='picture') {
	require_once PGV_ROOT.'includes/functions/functions_problem_report.php';
	$problem_report_picture=problem_report_picture();
	if ($problem_report_picture===null) {
		header('HTTP/1.0 404 Not Found');
		echo 'There is no such picture.';
		exit;
	}
	header('Content-Type: '.$problem_report_picture['type']);
	header('Content-Length: '.filesize($problem_report_picture['file']));
	header('Cache-Control: private, max-age=86400');
	header('X-Content-Type-Options: nosniff');
	readfile($problem_report_picture['file']);
	exit;
}
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD']!=='POST') {
	header('HTTP/1.0 405 Method Not Allowed');
	header('Allow: POST');
	echo $pgv_lang["problem_report_failed"];
	exit;
}

if (sent_POST('action')==='seen') {
	// Only answers that were there to be read are marked as read, however large a number is sent.
	require_once PGV_ROOT.'includes/functions/functions_problem_report.php';
	$problem_report_upto=is_string(sent_POST('upto')) && ctype_digit(sent_POST('upto')) && strlen(sent_POST('upto'))<10 ? (int)sent_POST('upto') : 0;
	$problem_report_seen=0;
	foreach (problem_report_answers() as $problem_report_answer) {
		if ($problem_report_answer->id<=$problem_report_upto) {
			$problem_report_seen=$problem_report_answer->id;
		}
	}
	if ($problem_report_seen) {
		set_user_setting(PGV_USER_ID, 'problem_report_seen', (string)$problem_report_seen);
	}
	echo 'seen';
	exit;
}

try {
	$problem_report=\YooperGEDView\Feedback\ProblemReport::fromSent(
		is_string(sent_POST('text')) ? sent_POST('text') : '',
		is_string(sent_POST('page')) ? sent_POST('page') : '',
		(string)$SERVER_URL,
		isset($_SERVER['HTTP_USER_AGENT']) ? (string)$_SERVER['HTTP_USER_AGENT'] : ''
	);
} catch (\YooperGEDView\Feedback\InvalidProblemReport $ex) {
	header('HTTP/1.0 400 Bad Request');
	echo $ex->reason===\YooperGEDView\Feedback\InvalidProblemReport::TOO_LONG ? $pgv_lang["problem_report_too_long"] : $pgv_lang["problem_report_empty"];
	exit;
}

$problem_report_to=get_user_id($WEBMASTER_EMAIL);
if (!$problem_report_to) {
	header('HTTP/1.0 500 Internal Server Error');
	echo $pgv_lang["problem_report_failed"];
	AddToLog('A report of a problem was not passed on: the tree has no contact for technical help.');
	exit;
}

$problem_report_message=array(
	'to'=>$WEBMASTER_EMAIL,
	'from'=>PGV_USER_NAME,
	'subject'=>$problem_report->subject($pgv_lang["problem_report_subject"]),
	'body'=>$problem_report->body($pgv_lang["problem_report_page"], (string)$SERVER_URL, $pgv_lang["problem_report_browser"]),
	'created'=>'',
	'method'=>get_user_setting($problem_report_to, 'contactmethod'),
	// The page is in the body: what addMessage() makes of 'url' is left out when an administrator is the sender
	'url'=>'',
);
// What the mail code prints when it fails is for a page; here the answer is one word or one sentence.
ob_start();
$problem_report_sent=addMessage($problem_report_message);
ob_end_clean();
if (!$problem_report_sent) {
	header('HTTP/1.0 500 Internal Server Error');
	echo $pgv_lang["problem_report_failed"];
	AddToLog('A report of a problem could not be kept or mailed.');
	exit;
}
// Every report is also kept in the bucket, which outlasts the message, with what the site's log says about
// the minutes before it (decision 165). A bucket that cannot be
// written to costs the user nothing: the report has been passed on.
if ((new \YooperGEDView\Feedback\ReportBucket((string)$INDEX_DIRECTORY))->add(time(), (string)PGV_USER_NAME, $problem_report, \YooperGEDView\Feedback\LogExcerpt::before((string)$INDEX_DIRECTORY, time()))===null) {
	AddToLog('A report of a problem was passed on, but could not be added to '.\YooperGEDView\Feedback\ReportBucket::FILE.'.');
}
echo 'sent';
