<?php
/**
 * What the button for reporting a problem (includes/problem_report.php) and the page behind it (problem.php)
 * both need to know: which of the signed-in user's messages are answers to their reports.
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

/**
 * The answers to their reports that the signed-in user has not yet said they have read, oldest first.
 * An answer is a reply to a report from the tree's contact for technical help or from an administrator:
 * anyone can send a message with any subject, so who sent it is what makes it an answer.
 *
 * @return \YooperGEDView\Feedback\ProblemAnswer[]
 */
function problem_report_answers() {
	global $pgv_lang, $WEBMASTER_EMAIL;

	if (!PGV_USER_ID) {
		return array();
	}
	$messages=getUserMessages(PGV_USER_NAME);
	$answerers=array();
	foreach ($messages as $message) {
		$from=(string)$message['from'];
		if (!isset($answerers[$from])) {
			$from_id=get_user_id($from);
			$answerers[$from]=$from_id && ($from===(string)$WEBMASTER_EMAIL || userIsAdmin($from_id));
		}
	}
	return \YooperGEDView\Feedback\ProblemAnswer::among(
		$messages,
		$pgv_lang["problem_report_subject"],
		array_map('strval', array_keys(array_filter($answerers))),
		(int)get_user_setting(PGV_USER_ID, 'problem_report_seen')
	);
}

/**
 * The picture the site has chosen for the button, if it is there and is a picture: its file and its type.
 * The choice is a path of plain names within the site (SiteChoices), so it leads nowhere else.
 *
 * @return array{file: string, type: string, changed: int}|null
 */
function problem_report_picture() {
	global $PROBLEM_REPORT_PICTURE;

	$types=array(IMAGETYPE_GIF=>'image/gif', IMAGETYPE_JPEG=>'image/jpeg', IMAGETYPE_PNG=>'image/png', IMAGETYPE_WEBP=>'image/webp');
	$path=(string)$PROBLEM_REPORT_PICTURE;
	if ($path==='' || strpos($path, '..')!==false) {
		return null;
	}
	$file=PGV_ROOT.$path;
	// Two megabytes is far more than a small round picture needs, and every page asks for it.
	if (!is_file($file) || !is_readable($file) || filesize($file)>2097152) {
		return null;
	}
	$size=@getimagesize($file);
	if (!is_array($size) || !isset($types[$size[2]])) {
		return null;
	}
	return array('file'=>$file, 'type'=>$types[$size[2]], 'changed'=>(int)filemtime($file));
}
