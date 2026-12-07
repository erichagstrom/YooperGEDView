<?php
/**
 * Where a user turns one-time codes at sign-in (two-factor sign-in) on and off for their own account.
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

define('PGV_SCRIPT_NAME', 'twofactor.php');
require './config.php';

// YooperGEDView: who may ask for this page is decided before it runs, from the table of what each page needs
// (YooperGEDView\Http\Access, called at the end of session.php).  The page had a check of its own here.

$two_factor_action=safe_POST('action', array('start', 'confirm', 'cancel', 'off'));
$two_factor_code=(string)safe_POST('code', '[0-9 ]{6,12}');
$two_factor_password=(string)safe_POST('password', '.{1,1000}');
$two_factor=new \YooperGEDView\Security\Totp();
$two_factor_message='';
$two_factor_done='';
$two_factor_paper=array();

if ($two_factor_action=='start' && twoFactorKey(PGV_USER_ID)==='') {
	// The key waits in the session until a code shows that the user's app has it.
	$_SESSION['two_factor_new_key']=$two_factor->newKey();
} elseif ($two_factor_action=='cancel') {
	unset($_SESSION['two_factor_new_key']);
} elseif ($two_factor_action=='confirm' && twoFactorKey(PGV_USER_ID)==='' && !empty($_SESSION['two_factor_new_key']) && $two_factor->isKey((string)$_SESSION['two_factor_new_key'])) {
	$two_factor_step=$two_factor->accept($_SESSION['two_factor_new_key'], $two_factor_code, time());
	if ($two_factor_step===null) {
		$two_factor_message=$pgv_lang["two_factor_wrong_code"];
	} else {
		set_user_setting(PGV_USER_ID, 'totp_key', $_SESSION['two_factor_new_key']);
		set_user_setting(PGV_USER_ID, 'totp_step', (string)$two_factor_step);
		// Codes to keep on paper for when the phone is gone: shown now, and never again
		$two_factor_recovery=new \YooperGEDView\Security\RecoveryCodes();
		$two_factor_paper=$two_factor_recovery->newCodes();
		set_user_setting(PGV_USER_ID, 'totp_recovery', $two_factor_recovery->toKeep($two_factor_paper));
		unset($_SESSION['two_factor_new_key']);
		// Whoever else is signed in as this user got in by the password alone
		endOtherSessions(PGV_USER_ID);
		AddToLog('One-time codes at sign-in turned on');
		$two_factor_done=$pgv_lang["two_factor_now_on"];
	}
} elseif ($two_factor_action=='off' && twoFactorKey(PGV_USER_ID)!=='') {
	// Turning it off takes what signing in takes: the password and a code.  A session left open is not enough.
	// Wrong ones count as failed sign-ins, so neither can be guessed at here any faster than there.
	$two_factor_throttle=signInThrottle();
	$two_factor_address=isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
	if ($two_factor_throttle->isBlocked(PGV_USER_NAME, $two_factor_address, time())) {
		$two_factor_message=$pgv_lang["too_many_logins"];
	} else {
		// The password first: a right code is spent only when it turns something off
		if (!(new \YooperGEDView\Security\PasswordHasher())->verify($two_factor_password, (string)get_user_password(PGV_USER_ID)) || twoFactorCodeAccepted(PGV_USER_ID, $two_factor_code)==='') {
			$two_factor_throttle->recordFailure(PGV_USER_NAME, $two_factor_address, time());
			AddToLog('One-time codes at sign-in not turned off: wrong password or code');
			$two_factor_message=$pgv_lang["two_factor_wrong_off"];
		} else {
			set_user_setting(PGV_USER_ID, 'totp_key', '');
			set_user_setting(PGV_USER_ID, 'totp_step', '');
			set_user_setting(PGV_USER_ID, 'totp_recovery', '');
			AddToLog('One-time codes at sign-in turned off');
			$two_factor_done=$pgv_lang["two_factor_now_off"];
		}
	}
}

print_header($pgv_lang["two_factor"]);

echo '<div class="center"><h2>', $pgv_lang["two_factor"], '</h2>';
echo '<p class="width60 center">', $pgv_lang["two_factor_about"], '</p>';
if ($REQUIRE_ADMIN_TWO_STEP && PGV_USER_IS_ADMIN && twoFactorKey(PGV_USER_ID)==='') {
	echo '<p class="width60 center"><b>', $pgv_lang["two_factor_required"], '</b></p>';
}
if ($two_factor_message!=='') {
	echo '<p><span class="error"><b>', $two_factor_message, '</b></span></p>';
}
if ($two_factor_done!=='') {
	echo '<p><b>', $two_factor_done, '</b></p>';
}
if ($two_factor_paper) {
	echo '<p class="width60 center">', $pgv_lang["two_factor_paper"], '</p>';
	echo '<p id="papercodes" style="font-family:monospace; font-size:120%;">', implode('<br />', $two_factor_paper), '</p>';
}

if (twoFactorKey(PGV_USER_ID)!=='') {
	echo '<p>', $pgv_lang["two_factor_is_on"], '</p>';
	echo '<form name="twofactoroff" method="post" action="twofactor.php">';
	echo '<input type="hidden" name="action" value="off" />';
	echo '<table class="facts_table center ', $TEXT_DIRECTION, '">';
	echo '<tr><td class="topbottombar" colspan="2">', $pgv_lang["two_factor_turn_off"], '</td></tr>';
	echo '<tr><td class="descriptionbox">', $pgv_lang["password"], '</td><td class="optionbox"><input type="password" name="password" size="20" autocomplete="current-password" /></td></tr>';
	echo '<tr><td class="descriptionbox">', $pgv_lang["two_factor_code"], '</td><td class="optionbox"><input type="text" name="code" size="10" maxlength="12" autocomplete="one-time-code" inputmode="numeric" /></td></tr>';
	echo '<tr><td class="topbottombar" colspan="2"><input type="submit" value="', $pgv_lang["two_factor_turn_off"], '" /></td></tr>';
	echo '</table></form>';
	echo '<p class="width60 center">', str_replace('#N#', (string)twoFactorPaperCodesLeft(PGV_USER_ID), $pgv_lang["two_factor_paper_left"]), '</p>';
	echo '<p class="width60 center">', $pgv_lang["two_factor_lost"], '</p>';
} elseif (!empty($_SESSION['two_factor_new_key']) && $two_factor->isKey((string)$_SESSION['two_factor_new_key'])) {
	$two_factor_key=$_SESSION['two_factor_new_key'];
	$two_factor_site=(string)parse_url(PGV_SERVER_NAME, PHP_URL_HOST);
	$two_factor_address=$two_factor->setupAddress($two_factor_key, $two_factor_site!=='' ? $two_factor_site : 'YooperGEDView', PGV_USER_NAME);
	echo '<p class="width60 center">', $pgv_lang["two_factor_scan"], '</p>';
	// The picture is drawn here, on the server: the key goes to no other site.
	$two_factor_picture=(new \TCPDF2DBarcode($two_factor_address, 'QRCODE,M'))->getBarcodeSVGcode(4, 4, 'black');
	$two_factor_picture=substr($two_factor_picture, (int)strpos($two_factor_picture, '<svg'));
	echo '<div style="background:#fff; padding:16px; display:inline-block;">', $two_factor_picture, '</div>';
	echo '<p>', $pgv_lang["two_factor_key"], ' <b style="font-family:monospace; font-size:120%;">', trim(chunk_split($two_factor_key, 4, ' ')), '</b></p>';
	echo '<form name="twofactorconfirm" method="post" action="twofactor.php">';
	echo '<input type="hidden" name="action" value="confirm" />';
	echo '<table class="facts_table center ', $TEXT_DIRECTION, '">';
	echo '<tr><td class="descriptionbox">', $pgv_lang["two_factor_code"], '</td><td class="optionbox"><input type="text" name="code" size="10" maxlength="12" autocomplete="one-time-code" inputmode="numeric" /></td></tr>';
	echo '<tr><td class="topbottombar" colspan="2"><input type="submit" value="', $pgv_lang["two_factor_turn_on"], '" /></td></tr>';
	echo '</table></form>';
	echo '<form name="twofactorcancel" method="post" action="twofactor.php"><input type="hidden" name="action" value="cancel" /><p><input type="submit" value="', $pgv_lang["cancel"], '" /></p></form>';
} else {
	echo '<p>', $pgv_lang["two_factor_is_off"], '</p>';
	echo '<form name="twofactorstart" method="post" action="twofactor.php"><input type="hidden" name="action" value="start" />';
	echo '<p><input type="submit" value="', $pgv_lang["two_factor_set_up"], '" /></p></form>';
}
echo '<p><a href="edituser.php">', $pgv_lang["editowndata"], '</a></p></div>';

print_footer();
