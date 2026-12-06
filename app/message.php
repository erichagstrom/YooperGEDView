<?php
/**
 * Send a message to a user in the system
 *
 * phpGedView: Genealogy Viewer
 * Copyright (C) 2002 to 2017  PGV Development Team.  All rights reserved.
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
 *
 * @package PhpGedView
 * @subpackage Admin
 * @version $Id: message.php 7159 2017-05-28 01:55:43Z canajun2eh $
 */

define('PGV_SCRIPT_NAME', 'message.php');
require './config.php';

loadLangFile("pgv_confighelp");

print_simple_header($pgv_lang["phpgedview_message"]);

$subject   =was_sent_REQUEST('subject'   ) ? sent_REQUEST('subject'   ) : '';
$url       =was_sent_REQUEST('url'       ) ? sent_REQUEST('url'       ) : '';
$method    =was_sent_REQUEST('method'    ) ? sent_REQUEST('method'    ) : 'messaging2';
$body      =was_sent_REQUEST('body'      ) ? sent_REQUEST('body'      ) : '';
$from_email=was_sent_REQUEST('from_email') ? sent_REQUEST('from_email') : '';
$from_name =was_sent_REQUEST('from_name' ) ? sent_REQUEST('from_name' ) : '';
$to        =was_sent_REQUEST('to'        ) ? sent_REQUEST('to'        ) : '';
$action    =was_sent_REQUEST('action'    ) ? sent_REQUEST('action'    ) : 'compose';
// YooperGEDView: a message is sent or deleted only when a form sent it by POST; in an address the action is
// dropped.  Sending had two guards of PhpGedView's, a switch in the session that looking at the form sets and
// the word "message.php" somewhere in the address come from, and neither is the session's token.
if (in_array($action, array('delete', 'send'), true) && sent_POST('action')!==$action) {
	$action='compose';
}
$from      =was_sent_REQUEST('from'      ) ? sent_REQUEST('from'      ) : '';
$time      =was_sent_REQUEST('time'      ) ? sent_REQUEST('time'      ) : '';

if (empty($to)) {
	print "<span class=\"error\">".$pgv_lang["no_to_user"]."</span><br />";
	print_simple_footer();
	exit;
}
// YooperGEDView: writing to many users at once is for administrators. PhpGedView checked that for "all" only,
// so anyone, signed in or not, could write to every user who had not signed in for six months or never had.
if (in_array($to, array("all", "never_logged", "last_6mo"), true) && !PGV_USER_IS_ADMIN) {
	print "<span class=\"error\">".$pgv_lang["no_to_user"]."</span><br />";
	print_simple_footer();
	exit;
}
// YooperGEDView: a visitor who has not signed in may write to the two users the tree names for that (its
// contact and its webmaster), whose links are what a visitor is shown. Not to any user whose name they guess.
if (!PGV_USER_ID && !in_array($to, array($CONTACT_EMAIL, $WEBMASTER_EMAIL), true)) {
	print "<span class=\"error\">".$pgv_lang["no_to_user"]."</span><br />";
	print_simple_footer();
	exit;
}
// YooperGEDView: who a message is from is not for the form to say. A signed-in user writes as themselves; a
// visitor gives a mail address. PhpGedView took a field called "from", so a message could carry any user's name.
if (PGV_USER_ID) {
	$from = PGV_USER_NAME;
	$from_email = '';
	$from_name = '';
} else {
	$from = get_user_id($from_email) ? '' : $from_email;
}

if (($action=="send")&&(isset($_SESSION["good_to_send"]))&&($_SESSION["good_to_send"]===true)) {
	$_SESSION["good_to_send"] = false;
	if (!get_user_id($from)) {
		// YooperGEDView: a visitor's address must have the form of one. PhpGedView accepted anything with an @ in it
		// and had the server look the host name up, which let a stranger make it ask for any name they liked.
		if (filter_var($from, FILTER_VALIDATE_EMAIL)===false) {
			print "<center><br /><span class=\"error\">".$pgv_lang["invalid_email"]."</span>\n";
			print "<br /><br /></center>";
			$action="compose";
		}
	}
	//-- check referer for possible spam attack
	if (!isset($_SERVER['HTTP_REFERER']) || stristr($_SERVER['HTTP_REFERER'],"message.php")===false) {
		print "<center><br /><span class=\"error\">Invalid page referer.</span>\n";
		print "<br /><br /></center>";
		AddToLog('Invalid page referer while trying to send a message.  Possible spam attack.');
		$action="compose";
	}
	// YooperGEDView: a visitor who has not signed in gets a few messages an hour, and all such visitors together
	// a number a day. Each one is mail to the tree's contact, sent by the site; PhpGedView had no limit.
	if ($action!="compose" && !PGV_USER_ID) {
		$visitor_messages=new \YooperGEDView\Security\VisitorMessageLimit(new \YooperGEDView\Security\VisitorMessageRepository(PGV_DB::getPDO(), $TBLPREFIX));
		$visitor_address=isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
		if ($visitor_messages->isReached($visitor_address, time())) {
			print "<center><br /><span class=\"error\">".$pgv_lang["too_many_messages"]."</span>\n";
			print "<br /><br /></center>";
			AddToLog('A message from a visitor was refused: the limit on such messages is reached.');
			$action="refused";
		} else {
			$visitor_messages->record($visitor_address, time());
		}
	}
	if ($action=="send") {
		$bulkMail = false;
		$toarray = array($to);
		if ($to == "all") {
			$bulkMail = true;
			$toarray = get_all_users();
		}
		if ($to == "never_logged") {
			$bulkMail = true;
			$toarray = array();
			foreach (get_all_users() as $user_id=>$user_name) {
				// SEE Bug [ 1827547 ] Message to inactive users sent to newcomers
				if (get_user_setting($user_id,'verified_by_admin')=="yes" && get_user_setting($user_id, 'reg_timestamp') > get_user_setting($user_id, 'sessiontime')) {
					$toarray[$user_id] = $user_name;
				}
			}
		}
		if ($to == "last_6mo") {
			$bulkMail = true;
			$toarray = array();
			$sixmos = 60*60*24*30*6;	//-- timestamp for six months
			foreach (get_all_users() as $user_id=>$user_name) {
				// SEE Bug [ 1827547 ] Message to inactive users sent to newcomers
				if (get_user_setting($user_id,'sessiontime')>0 && (time() - get_user_setting($user_id, 'sessiontime') > $sixmos)) {
					$toarray[$user_id] = $user_name;
				}
				//-- not verified by registration past 6 months
				else if (get_user_setting($user_id, 'verified_by_admin')!="yes" && (time() - get_user_setting($user_id, 'reg_timestamp') > $sixmos)) {
					$toarray[$user_id] = $user_name;
				}
			}
		}
		$i = 0;
		foreach($toarray as $to) {
			$to_user_id=get_user_id($to);
			$message = array();
			$message["to"]=$to;
			$message["from"]=$from;
			if (!empty($from_name)) {
				$message["from_name"] = $from_name;
				$message["from_email"] = $from_email;
			}
			$message["subject"] = $subject;
			$url = preg_replace("/".session_name()."=.*/", "", $url);
			$message["body"] = $body;
			$message["created"] = $time;
			$message["method"] = get_user_setting($to_user_id, 'contactmethod');
			$message["url"] = $url.'&amp;ged='.$GEDCOM;
			if ($i>0) $message["no_from"] = true;
			$message['bulkMail'] = $bulkMail;
			if (addMessage($message)){
				if ($to_user_id) {
					print str_replace("#TO_USER#", "<b>".getUserFullName($to_user_id)."</b>", $pgv_lang["message_sent"]);
					print "<br />";
				} else {
					AddToLog('Invalid TO user.'.$to.' Possible spam attack.');
				}
			} else {
				echo '<span class="error">', $pgv_lang["message_failed"], '</span><br /';
				AddToLog('Unable to send message.  TO:'.$to.' FROM:'.$from);
			}
			$i++;
		}
	}
}
else if ($action=="send") AddToLog('Invalid Compose Session while trying to send a message.  Possible spam attack.');

if ($action=="compose") {
	// YooperGEDView: what was sent goes back into the form as text, not as HTML.
	foreach (array('subject', 'url', 'body', 'from_email', 'from_name') as $form_field) {
		$$form_field = htmlspecialchars((string)$$form_field, ENT_QUOTES, 'UTF-8');
	}
	print '<span class="subheaders">'.$pgv_lang["message"].'</span>';
	$_SESSION["good_to_send"] = true;
	?>
	<script language="JavaScript" type="text/javascript">
		function validateEmail(email) {
			if (email.value.search("(.*)@(.*)")==-1) {
				alert('<?php print $pgv_lang["invalid_email"]; ?>');
				email.focus();
				return false;
			}
			return checkForm(document.messageform);
		}
		function checkForm(frm) {
			if (frm.subject.value=="") {
				alert('<?php print $pgv_lang["enter_subject"]; ?>');
				document.messageform.subject.focus();
				return false;
			}
			if (frm.body.value=="") {
				alert('<?php print $pgv_lang["enter_body"]; ?>');
				document.messageform.body.focus();
				return false;
			}
			return true;
		}
	</script>
	<?php
	if (!PGV_USER_ID) {
		print "<br /><br />".$pgv_lang["message_instructions"];
	}
	print "<br /><form name=\"messageform\" method=\"post\" action=\"message.php\" onsubmit=\"t = new Date(); document.messageform.time.value=t.toUTCString(); ";
	if (!PGV_USER_ID) print "return validateEmail(document.messageform.from_email);";
	else print "return checkForm(this);";
	print "\">\n";
	print "<table>\n";
	$toMethod = 'messaging2';
	if ($to != 'all' && $to != 'never_logged' && $to != 'last_6mo') {
		$to_user_id=get_user_id($to);
		if ($to_user_id) {
			$lang_temp = "lang_name_".get_user_setting($to_user_id, 'language');
			$touserName = getUserFullName($to_user_id);
			$toMethod = get_user_setting($to_user_id, 'contactmethod');

			print "<tr><td></td><td>".str_replace("#TO_USER#", "<b>".$touserName."</b>", $pgv_lang["sending_to"])."<br />";
			print str_replace("#USERLANG#", "<b>".$pgv_lang[$lang_temp]."</b>", $pgv_lang["preferred_lang"])."</td></tr>\n";
		}
	}

	if (!PGV_USER_ID){
		print "<tr><td valign=\"top\" width=\"15%\" align=\"right\">".$pgv_lang["message_from_name"]."</td>";
		print "<td><input type=\"text\" name=\"from_name\" size=\"40\" value=\"$from_name\" /></td></tr><tr><td valign=\"top\" align=\"right\">".$pgv_lang["message_from"]."</td><td><input type=\"text\" name=\"from_email\" size=\"40\" value=\"$from_email\" /><br />".$pgv_lang["provide_email"]."<br /><br /></td></tr>\n";
	}
	print "<tr><td align=\"right\">".$pgv_lang["message_subject"]."</td>";
	print "<td>";
	if (PGV_USER_ID){
		print "<input type=\"hidden\" name=\"from\" value=\"".PGV_USER_NAME."\" />\n";
	}
	print "<input type=\"hidden\" name=\"action\" value=\"send\" />\n";
	print "<input type=\"hidden\" name=\"to\" value=\"".htmlspecialchars((string)$to, ENT_QUOTES, 'UTF-8')."\" />\n";
	print "<input type=\"hidden\" name=\"time\" value=\"\" />\n";
	print "<input type=\"hidden\" name=\"method\" value=\"$toMethod\" />\n";
	print "<input type=\"hidden\" name=\"url\" value=\"$url\" />\n";
	print "<input type=\"text\" name=\"subject\" size=\"50\" value=\"$subject\" /><br /></td></tr>\n";
	print "<tr><td valign=\"top\" align=\"right\">".$pgv_lang["message_body"]."<br /></td><td><textarea name=\"body\" cols=\"50\" rows=\"7\">$body</textarea><br /></td></tr>\n";
	print "<tr><td></td><td><input type=\"submit\" value=\"".$pgv_lang["send"]."\" /></td></tr>\n";
	print "</table>\n";
	print "</form>\n";
	if ($toMethod=="messaging2") print $pgv_lang["messaging2_help"];
}
else if ($action=="delete") {
	$id=safe_POST('id', PGV_REGEX_INTEGER); // YooperGEDView: it was never read, so nothing was ever deleted here
	if ($id!==null && user_may_change_item('message', $id) && deleteMessage($id)) print $pgv_lang["message_deleted"]; // YooperGEDView: only a message written to the reader
}
print "<center><br /><br /><a href=\"javascript:;\" onclick=\"if (window.opener.refreshpage) window.opener.refreshpage(); window.close();\">".$pgv_lang["close_window"]."</a><br /></center>";

print_simple_footer();
?>
