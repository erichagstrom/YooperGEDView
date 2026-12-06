<?php
/**
 * Startup and session logic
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
 * @subpackage admin
 * @version $Id: session.php 7170 2017-10-18 11:12:33Z canajun2eh $
 */

// PGV_SCRIPT_NAME is defined in each script that the user is permitted to load.
if (!defined('PGV_SCRIPT_NAME')) {
	header('HTTP/1.0 403 Forbidden');
	exit;
}

// Identify ourself
// YooperGEDView: from its first release the program goes by its own name and number (docs/DECISIONS.md, 156).
// The constants keep their names: the inherited code asks for them in some two hundred places.
define('PGV_PHPGEDVIEW',      'YooperGEDView');
define('PGV_VERSION',         '5.0.0');
define('PGV_VERSION_RELEASE', 'alpha.1'); // 'alpha.1', 'beta.1', 'rc.1', '', etc.
define('PGV_VERSION_TEXT',    trim(PGV_VERSION.' '.PGV_VERSION_RELEASE));
define('PGV_PHPGEDVIEW_URL',  'https://github.com/erichagstrom/YooperGEDView');
define('PGV_PHPGEDVIEW_WIKI', 'http://wiki.phpgedview.net');
define('PGV_TRANSLATORS_URL', 'https://sourceforge.net/projects/phpgedview/forums/forum/294245');

// Enable debugging output?
define('PGV_DEBUG',      false);
define('PGV_DEBUG_SQL',  false);
define('PGV_DEBUG_PRIV', false);

// Error reporting
define('PGV_ERROR_LEVEL', 2); // 0=none, 1=minimal, 2=full

// Required version of database tables/columns/indexes/etc.
define('PGV_SCHEMA_VERSION', 21);

// Environmental requirements
define('PGV_REQUIRED_PHP_VERSION',     '8.3.0');
define('PGV_REQUIRED_MYSQL_VERSION',   '4.1');   // Not enforced
define('PGV_REQUIRED_SQLITE_VERSION',  '3.2.6'); // Not enforced, PHP5.2.0/PDO is 3.3.7
define('PGV_REQUIRED_PRIVACY_VERSION', '3.1');
define('PGV_ACTUAL_PHP_VERSION',       PHP_VERSION);	// Function print_text() needs this

// Regular expressions for validating user input, etc.
define('PGV_REGEX_XREF',     '[A-Za-z0-9:_-]+');
define('PGV_REGEX_MODNAME',  '[\/A-Za-z0-9_-]+');
define('PGV_REGEX_TAG',      '[_A-Z][_A-Z0-9]*');
define('PGV_REGEX_INTEGER',  '-?\d+');
define('PGV_REGEX_ALPHA',    '[a-zA-Z]+');
define('PGV_REGEX_ALPHANUM', '[a-zA-Z0-9]+');
define('PGV_REGEX_BYTES',    '[0-9]+[bBkKmMgG]?');
define('PGV_REGEX_USERNAME', '[^<>"%{};]+');
define('PGV_REGEX_NOSCRIPT', '[^<>"&%{};]+');
define('PGV_REGEX_URL',      '[\/0-9A-Za-z_!~*\'().;?:@&=+$,%#-]+'); // Simple list of valid chars
define('PGV_REGEX_EMAIL',    '[^\s<>"&%{};@]+@[^\s<>"&%{};@]+');
define('PGV_REGEX_UNSAFE',   '[\x00-\xFF]*'); // Use with care and apply additional validation!

// UTF8 representation of various characters
define('PGV_UTF8_BOM',    "\xEF\xBB\xBF"); // U+FEFF
define('PGV_UTF8_MALE',   "\xE2\x99\x82"); // U+2642
define('PGV_UTF8_FEMALE', "\xE2\x99\x80"); // U+2640

// UTF8 control codes affecting the BiDirectional algorithm (see http://www.unicode.org/reports/tr9/)
define('PGV_UTF8_LRM',    "\xE2\x80\x8E"); // U+200E  (Left to Right mark:  zero-width character with LTR directionality)
define('PGV_UTF8_RLM',    "\xE2\x80\x8F"); // U+200F  (Right to Left mark:  zero-width character with RTL directionality)
define('PGV_UTF8_LRO',    "\xE2\x80\xAD"); // U+202D  (Left to Right override: force everything following to LTR mode)
define('PGV_UTF8_RLO',    "\xE2\x80\xAE"); // U+202E  (Right to Left override: force everything following to RTL mode)
define('PGV_UTF8_LRE',    "\xE2\x80\xAA"); // U+202A  (Left to Right embedding: treat everything following as LTR text)
define('PGV_UTF8_RLE',    "\xE2\x80\xAB"); // U+202B  (Right to Left embedding: treat everything following as RTL text)
define('PGV_UTF8_PDF',    "\xE2\x80\xAC"); // U+202C  (Pop directional formatting: restore state prior to last LRO, RLO, LRE, RLE)

// Alternatives to BMD events for lists, charts, etc.
define('PGV_EVENTS_BIRT', 'BIRT|CHR|BAPM|_BRTM|ADOP');
define('PGV_EVENTS_DEAT', 'DEAT|BURI|CREM');
define('PGV_EVENTS_MARR', 'MARR|MARB');
define('PGV_EVENTS_DIV',  'DIV|ANUL|_SEPR');

// Use these line endings when writing files on the server
define('PGV_EOL', "\r\n");

// Gedcom specification/definitions
define ('PGV_GEDCOM_LINE_LENGTH', 255-strlen(PGV_EOL)); // Characters, not bytes

// Use these tags to wrap embedded javascript consistently
define('PGV_JS_START', "\n<script type=\"text/javascript\">\n//<![CDATA[\n");
define('PGV_JS_END',   "\n//]]>\n</script>\n");

// Used in Google charts
define ('PGV_GOOGLE_CHART_ENCODING', 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-.');

// Maximum number of results in auto-complete fields
define('PGV_AUTOCOMPLETE_LIMIT', 500);

// Privacy constants
define('PGV_PRIV_PUBLIC',  2); // Allows non-authenticated public visitors to view the marked information
define('PGV_PRIV_USER',    1); // Allows authenticated users to access the marked information
define('PGV_PRIV_NONE',    0); // Allows admin users to access the marked information
define('PGV_PRIV_HIDE',   -1); // Hide the item to all users including the admin
// Older config files use variables instead of constants
$PRIV_PUBLIC = PGV_PRIV_PUBLIC;
$PRIV_USER   = PGV_PRIV_USER;
$PRIV_NONE   = PGV_PRIV_NONE;
$PRIV_HIDE   = PGV_PRIV_HIDE;

// For performance, it is quicker to refer to files using absolute paths
define ('PGV_ROOT', realpath(dirname(dirname(__FILE__))).DIRECTORY_SEPARATOR);

// New setting, added to config.php in 4.2.0
if (!isset($DB_UTF8_COLLATION)) {
	$DB_UTF8_COLLATION=false;
}

// New setting, added to config.php in 4.1.4
if (!isset($DBPORT)) {
	$DBPORT='';
}

@ini_set('arg_separator.output', '&amp;');
// Errors are reported in full. Whether they are shown or only logged is the server's choice (display_errors,
// log_errors); the program no longer overrides it.
error_reporting(E_ALL);

// PHP too old?
if (version_compare(PHP_VERSION, PGV_REQUIRED_PHP_VERSION)<0) {
	die ('<html><body><p style="color: red;">This program requires PHP version '.PGV_REQUIRED_PHP_VERSION.' or later.</p><p>Your server is running PHP version '.PHP_VERSION.'.</p></body></html>');
}

//-- setup execution timer
$start_time=microtime(true);

// Split the request "protocol://host:port/path/to/script.php?var=value" into parts
// PGV_SERVER_NAME  = protocol://host:port
// PGV_SCRIPT_PATH  = /path/to/   (begins and ends with /)
// PGV_SCRIPT_NAME  = script.php  (already defined in the calling script)
// PGV_QUERY_STRING = ?var=value (still TODO - need to refactor REQUEST_URI and QUERY_STRING)

// The site's own address, when it has been given (SITE_URL in the container image), comes before anything the
// request says.  A request can name any host it likes, and a link mailed to a user, with the key to a new
// password in it, would lead there.
// Whether this request came over HTTPS is still the request's to say (by way of a trusted proxy, if there is
// one): the session cookie and the browser's rules follow it, as well as the address the site was given.
define('PGV_REQUEST_IS_HTTPS', !empty($_SERVER['HTTPS']) && in_array($_SERVER['HTTPS'], array('1', 'on', 'On', 'ON')));
$pgv_site_url=empty($PGV_SITE_URL) ? false : parse_url($PGV_SITE_URL);
if (is_array($pgv_site_url) && isset($pgv_site_url['scheme'], $pgv_site_url['host']) && in_array($pgv_site_url['scheme'], array('http', 'https'), true)) {
	define('PGV_SITE_URL_IS_SET', true);
	define('PGV_SERVER_NAME', $pgv_site_url['scheme'].'://'.$pgv_site_url['host'].(isset($pgv_site_url['port']) ? ':'.$pgv_site_url['port'] : ''));
	define('PGV_SCRIPT_PATH', rtrim(isset($pgv_site_url['path']) ? $pgv_site_url['path'] : '', '/').'/');
} else {
	define('PGV_SITE_URL_IS_SET', false);
	define('PGV_SERVER_NAME',
		(empty($_SERVER['HTTPS']) || !in_array($_SERVER['HTTPS'], array('1', 'on', 'On', 'ON')) ?  'http://' : 'https://').
		(empty($_SERVER['SERVER_NAME']) ? '' : $_SERVER['SERVER_NAME']).
		(empty($_SERVER['SERVER_PORT']) || $_SERVER['SERVER_PORT']==80 ? '' : ':'.$_SERVER['SERVER_PORT'])
	);

	// SCRIPT_NAME should always be correct, but is not always present.
	// PHP_SELF should always be present, but may have trailing path: /path/to/script.php/FOO/BAR
	if (!empty($_SERVER['SCRIPT_NAME'])) {
		// PHP 5.3 only
		//define('PGV_SCRIPT_PATH', stristr($_SERVER['SCRIPT_NAME'], PGV_SCRIPT_NAME, true));
		define('PGV_SCRIPT_PATH', substr($_SERVER['SCRIPT_NAME'], 0, stripos($_SERVER['SCRIPT_NAME'], PGV_SCRIPT_NAME)));
	} elseif (!empty($_SERVER['PHP_SELF'])) {
		// PHP 5.3 only
		//define('PGV_SCRIPT_PATH', stristr($_SERVER['PHP_SELF'], PGV_SCRIPT_NAME, true));
		define('PGV_SCRIPT_PATH', substr($_SERVER['PHP_SELF'], 0, stripos($_SERVER['PHP_SELF'], PGV_SCRIPT_NAME)));
	} else {
		// No server settings - probably running as a command line script
		define('PGV_SCRIPT_PATH', '/');
	}
}
unset($pgv_site_url);

// If we have a preferred URL (e.g. https instead of http, or www.example.com instead of
// www.isp.com/~example), then redirect to it.
if (!empty($SERVER_URL) && $SERVER_URL != PGV_SERVER_NAME.PGV_SCRIPT_PATH) {
	header('Location: '.$SERVER_URL);
	exit;
} else $SERVER_URL = PGV_SERVER_NAME.PGV_SCRIPT_PATH;	// some scripts still need this

// Microsoft IIS servers don't set REQUEST_URI, so generate it for them.
if (!isset($_SERVER['REQUEST_URI']))  {
	$_SERVER['REQUEST_URI']=substr($_SERVER['PHP_SELF'], 1);
	if (isset($_SERVER['QUERY_STRING'])) {
		$_SERVER['REQUEST_URI'].='?'.$_SERVER['QUERY_STRING'];
	}
}

//-- load file for language settings
require PGV_ROOT.'includes/lang_settings_std.php';
$Languages_Default = true;
// YooperGEDView: a lang_settings.php in the index folder is not run.  PhpGedView wrote one there when an
// administrator chose which languages a site offers, and ran it on every page; this program has English only
// and no page that writes the file, so one that is there was left by an old site or put there by someone else.

//-- build array of active languages (required for config override check)
$pgv_lang_use = array();
foreach ($language_settings as $key => $value) {
	$pgv_lang_use[$key] = $value['pgv_lang_use'];
}
// YooperGEDView: a request for an unsupported or inactive language was taken out of PHP's request array here.  It is
// refused where the language is chosen, further down.

/**
 * Cleanup some variables
 */

if (empty($_SERVER['QUERY_STRING'])) {
	$QUERY_STRING='';
} else {
	$QUERY_STRING=str_ireplace(
		array('&','<', 'show_context_help=no', 'show_context_help=yes'),
		array('&amp;','&lt;', '', ''),
		urldecode($_SERVER['QUERY_STRING'])
	);
}
//-- The original query string will be checked for script injection
//   during the hacking check in session_spider.php
define('PGV_QUERY_STRING', $QUERY_STRING);

/**
 * A site that cannot serve pages yet says so plainly.  There is no web installer: see README.md.
 * @param string $message
 */
function site_not_ready($message) {
	header('HTTP/1.1 503 Service Unavailable');
	header('Content-Type: text/plain; charset=UTF-8');
	header('Cache-Control: no-store');
	echo $message;
	exit;
}

//-- if not configured then say so
if (!$CONFIGURED) {
	// YooperGEDView: no page is an exception. There is no page to set the site up on; that is done in its environment.
	if ($PGV_SETTINGS_PROBLEM!='') {
		site_not_ready('This site cannot start: a setting in its environment is not right. '.$PGV_SETTINGS_PROBLEM);
	}
	site_not_ready('This site is not set up yet. Its database is named in its environment (DB_NAME, DB_HOST, DB_USER, DB_PASSWORD), and DB_NAME is not set.');
}
//-- allow user to cancel
ignore_user_abort(false);

// try and set the memory limit
if (empty($PGV_MEMORY_LIMIT)) $PGV_MEMORY_LIMIT = '32M';
@ini_set('memory_limit', $PGV_MEMORY_LIMIT);

// Application configuration data - things that aren't (yet) user-editable
require PGV_ROOT.'includes/config_data.php';

//--load common functions
require  PGV_ROOT.'includes/functions/functions.php';
require  PGV_ROOT.'includes/functions/functions_name.php';
if (PGV_DEBUG) require  PGV_ROOT.'includes/functions/functions_debug.php';		// Make debugging functions available
//-- set the error handler
set_error_handler('pgv_error_handler');


// Connect to the database
require PGV_ROOT.'includes/functions/functions_db.php';
require PGV_ROOT.'includes/classes/class_pgv_db.php';
try {
	// remove escape codes before using PW
	$DBPASS=str_replace(array("\\\\", "\\\"", "\\\$"), array("\\", "\"", "\$"), $DBPASS);
	PGV_DB::createInstance($DBTYPE, $DBHOST, $DBPORT, $DBNAME, $DBUSER, $DBPASS, $DB_UTF8_COLLATION);
	unset($DBUSER, $DBPASS);
	try {
		PGV_DB::updateSchema(PGV_ROOT.'includes/db_schema/', 'PGV_SCHEMA_VERSION', PGV_SCHEMA_VERSION);
	} catch (PDOException $ex) {
		// The schema update scripts should never fail.  If they do, there is no clean recovery.
		die($ex);
	}
} catch (PDOException $ex) {
	// Can't connect to the DB?  The visitor is told so further down.
}

// New code (src/) and the libraries are loaded by Composer, one folder above the program
if (!file_exists(PGV_ROOT.'../vendor/autoload.php')) {
	die('Libraries are missing. Run "composer install" in the folder above the program.');
}
require_once PGV_ROOT.'../vendor/autoload.php';

// What the administrator chose for the whole site (SiteChoices), from the database; what PhpGedView shipped
// for anything not chosen.  YooperGEDView: these were lines in config.php, which the settings page rewrote.
$PGV_CHOICES_PROBLEM = '';
$site_choices = \YooperGEDView\Site\SiteChoices::defaults();
if (PGV_DB::isConnected()) {
	try {
		$site_choices = (new \YooperGEDView\Site\SiteChoicesRepository(PGV_DB::getPDO(), $TBLPREFIX))->find();
	} catch (\YooperGEDView\Site\InvalidSiteChoices $ex) {
		// The site runs on the defaults; the administration page says why, and saving the choices again mends it.
		$PGV_CHOICES_PROBLEM = $ex->getMessage();
		unset($ex);
	}
}
foreach ($site_choices->variables() as $site_choice_name=>$site_choice_value) {
	$$site_choice_name=$site_choice_value;
}
unset($site_choices, $site_choice_name, $site_choice_value);

// A new password must be this long, wherever it is set (PasswordPolicy).  Not used for signing in.
define('PGV_REGEX_PASSWORD', '.{'.\YooperGEDView\Security\PasswordPolicy::MIN_LENGTH.','.\YooperGEDView\Security\PasswordPolicy::MAX_LENGTH.'}');

// What the browser may do with pages from this site (SecurityHeaders)
foreach ((new \YooperGEDView\Security\SecurityHeaders())->forPage((PGV_REQUEST_IS_HTTPS || strpos(PGV_SERVER_NAME, 'https://')===0)) as $security_header_name=>$security_header_value) {
	header($security_header_name.': '.$security_header_value);
}
unset($security_header_name, $security_header_value);

// The authentication interface includes logging - which may be to the database
require_once PGV_ROOT.'includes/authentication.php';

// Determine browser type
$BROWSERTYPE = 'other';
if (!empty($_SERVER['HTTP_USER_AGENT'])) {
	if (stristr($_SERVER['HTTP_USER_AGENT'], 'Opera')) {
		$BROWSERTYPE = 'opera';
	} elseif (stristr($_SERVER['HTTP_USER_AGENT'], 'Netscape')) {
		$BROWSERTYPE = 'netscape';
	} elseif (stristr($_SERVER['HTTP_USER_AGENT'], 'Gecko')) {
		$BROWSERTYPE = 'mozilla';
	} elseif (stristr($_SERVER['HTTP_USER_AGENT'], 'MSIE')) {
		$BROWSERTYPE = 'msie';
	}
}

//-- load up the code to check for spiders
require PGV_ROOT.'includes/session_spider.php';

// Start the php session
$PGV_SESSION_POLICY = new \YooperGEDView\Security\SessionPolicy($PGV_SESSION_TIME>0 ? (int)$PGV_SESSION_TIME : 7200);
session_set_cookie_params($PGV_SESSION_POLICY->cookieOptions(PGV_SCRIPT_PATH, (PGV_REQUEST_IS_HTTPS || strpos(PGV_SERVER_NAME, 'https://')===0)));
// The session id comes from the cookie only, and only an id this site issued is accepted.
// Search engines are the exception: session_spider.php gives each one a fixed id of its own.
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
ini_set('session.use_strict_mode', $SEARCH_SPIDER ? '0' : '1');

if ($PGV_SESSION_TIME>0) {
	session_cache_expire($PGV_SESSION_TIME/60);
}
if (!empty($PGV_SESSION_SAVE_PATH)) {
	session_save_path($PGV_SESSION_SAVE_PATH);
}

session_start();

// A search engine's session is shared by everything that sends its name: it never carries a user
if ($SEARCH_SPIDER) {
	$_SESSION['pgv_user'] = '';
}

// A signed-in session that has not been used for the session time is ended
if (!empty($_SESSION['pgv_user']) && $PGV_SESSION_POLICY->isIdle(isset($_SESSION['last_activity']) ? (int)$_SESSION['last_activity'] : 0, time())) {
	$_SESSION = array();
	session_regenerate_id(true);
	$_SESSION['initiated'] = true;
}
$_SESSION['last_activity'] = time();

// A session from before the user's password was last changed is ended: it carries an older mark than the
// user now has (see endOtherSessions)
if (!empty($_SESSION['pgv_user']) && PGV_DB::isConnected() && (string)get_user_setting($_SESSION['pgv_user'], 'session_mark')!==(isset($_SESSION['session_mark']) ? (string)$_SESSION['session_mark'] : '')) {
	$_SESSION = array();
	session_regenerate_id(true);
	$_SESSION['initiated'] = true;
}

// check whether it is necessary to regenerate a new session, destroying the current one
// added SOAP_CONNECTED for SOAP session persistence (otherwise only one request per authentication is allowed)
if (!$SEARCH_SPIDER && !isset($_SESSION['initiated']) && !isset($_SESSION['SOAP_CONNECTED'])) {
	// A new session, so prevent session fixation attacks by choosing a new PHPSESSID.
	session_regenerate_id(true);
	$_SESSION['initiated']=true;
} else {
	// An existing session
}

// Forged requests, part one: many pages change things on a plain link, which the token below does not cover.
// When another site sends a signed-in visitor to an address that carries parameters, nothing is done until
// the visitor has confirmed with a click made on this site (CrossSiteRequestPolicy).
if (!empty($_SESSION['pgv_user']) && !empty($_SERVER['QUERY_STRING']) && isset($_SERVER['REQUEST_URI'], $_SERVER['HTTP_HOST'])) {
	$cross_site_policy = new \YooperGEDView\Security\CrossSiteRequestPolicy();
	if ($cross_site_policy->isCrossSite(
		isset($_SERVER['HTTP_SEC_FETCH_SITE']) ? (string)$_SERVER['HTTP_SEC_FETCH_SITE'] : '',
		isset($_SERVER['HTTP_REFERER']) ? (string)$_SERVER['HTTP_REFERER'] : '',
		(string)$_SERVER['HTTP_HOST']
	)) {
		// Only an address on this site may be offered: one "/" at the start, never two
		$continue_url = preg_match('~^/(?![/\\\\])~', $_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : PGV_SCRIPT_PATH;
		// Why, for whoever looks into a notice nobody expected (decision 163): the browser's words, no address
		AddToLog('The "another site" notice was shown for '.PGV_SCRIPT_NAME.': '.$cross_site_policy->describe(
			array(
				'Site'=>isset($_SERVER['HTTP_SEC_FETCH_SITE']) ? (string)$_SERVER['HTTP_SEC_FETCH_SITE'] : '',
				'Mode'=>isset($_SERVER['HTTP_SEC_FETCH_MODE']) ? (string)$_SERVER['HTTP_SEC_FETCH_MODE'] : '',
				'Dest'=>isset($_SERVER['HTTP_SEC_FETCH_DEST']) ? (string)$_SERVER['HTTP_SEC_FETCH_DEST'] : '',
				'User'=>isset($_SERVER['HTTP_SEC_FETCH_USER']) ? (string)$_SERVER['HTTP_SEC_FETCH_USER'] : '',
			),
			isset($_SERVER['HTTP_REFERER']) ? (string)$_SERVER['HTTP_REFERER'] : '',
			(string)$_SERVER['HTTP_HOST']
		));
		session_write_close();
		header('Content-Type: text/html; charset=UTF-8');
		header('Cache-Control: no-store');
		header('X-Frame-Options: DENY');
		echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Continue?</title></head><body>';
		echo '<p>You are signed in, and another site has sent you to this address:</p>';
		echo '<p><code>', htmlspecialchars($continue_url, ENT_QUOTES, 'UTF-8'), '</code></p>';
		echo '<p>If you meant to come here, <a href="', htmlspecialchars($continue_url, ENT_QUOTES, 'UTF-8'), '">continue</a>. ';
		echo 'If you did not, close this page: nothing has been done.</p></body></html>';
		exit;
	}
	unset($cross_site_policy);
}

// Forged requests, part two: anything other than a plain read must send back the session's token (CsrfProtection)
if (!in_array(isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET', array('GET', 'HEAD', 'OPTIONS'))) {
	if (was_sent_POST('csrf') && is_string(sent_POST('csrf'))) {
		$csrf_sent = sent_POST('csrf');
	} else {
		$csrf_sent = isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '';
	}
	if (!csrfProtection()->isValid(isset($_SESSION['csrf']) ? (string)$_SESSION['csrf'] : '', $csrf_sent)) {
		header('HTTP/1.0 403 Forbidden');
		header('Content-Type: text/plain; charset=UTF-8');
		echo 'This form is no longer valid, most likely because you have signed in or out, or been away for a while, since the page was loaded. Go back, reload the page and try again.';
		exit;
	}
	unset($csrf_sent);
}
// Uploaded files: each must pass the upload policy before any page code sees it (UploadPolicy)
if (!empty($_FILES)) {
	$upload_refusal = uploaded_files_refusal();
	if ($upload_refusal!==null) {
		header('HTTP/1.0 400 Bad Request');
		header('Content-Type: text/plain; charset=UTF-8');
		echo $upload_refusal, ' Nothing was saved. Go back and choose another file.';
		exit;
	}
	unset($upload_refusal);
}

// The token is added to every form sent by POST as the page goes out, so that no page can leave it out.
// File downloads are not pages and are not held in memory for this.
if (!in_array(PGV_SCRIPT_NAME, array('downloadbackup.php', 'mediafirewall.php', 'imageflush.php')) && !(PGV_SCRIPT_NAME=='downloadgedcom.php' && was_sent_REQUEST('action') && sent_REQUEST('action')=='download')) {
	// YooperGEDView: the session is given its token here, not as the page goes out.  Several pages (the home
	// pages, a person's, a source's) close the session before they print anything: a token first made after
	// that was in the page's forms but never kept, and those forms were refused until another page had kept one.
	if (empty($_SESSION['csrf'])) {
		try {
			$_SESSION['csrf']=csrfProtection()->newToken();
		} catch (Exception $ex) {
			// As in csrf_protect_page(): the forms go out without the token and will be refused when sent
		}
	}
	ob_start('csrf_protect_page');
}

// Set the active GEDCOM
if (was_sent_REQUEST('ged')) {
	// .... from the URL or form action
	$GEDCOM=sent_REQUEST('ged');
} elseif (was_sent_REQUEST('GEDCOM')) {
	// .... is this used ????
	$GEDCOM=sent_REQUEST('GEDCOM');
} elseif (isset($_SESSION['GEDCOM'])) {
	// .... the most recently used one
	$GEDCOM=$_SESSION['GEDCOM'];
} else {
	// .... we'll need to query the DB to find one
	$GEDCOM='';
}

require PGV_ROOT.'config_gedcom.php'; // Load default gedcom settings

// Missing/invalid gedcom - pick any one!
try {
	// Does the requested GEDCOM exist?
	$ged_id=get_id_from_gedcom($GEDCOM);
	if (!$ged_id) {
		// Try the site default
		$GEDCOM=get_site_setting('DEFAULT_GEDCOM');
		$ged_id=get_id_from_gedcom($GEDCOM);
		// Try any one
		if (!$ged_id) {
			foreach (get_all_gedcoms() as $ged_id=>$GEDCOM) {
				if (get_gedcom_setting($ged_id, 'imported')) {
					break;
				}
			}
		}
	}
	define('PGV_GEDCOM', $GEDCOM);
	define('PGV_GED_ID', $ged_id);
	load_privacy_file(PGV_GED_ID);
	// YooperGEDView: the tree's settings are data in the database, not a PHP file that is run here.
	foreach (tree_settings_for_code(PGV_GED_ID) as $tree_setting_name=>$tree_setting_value) { $$tree_setting_name=$tree_setting_value; }
} catch (PDOException $ex) {
	// No DB available?
	require 'privacy.php';
	define('PGV_GEDCOM', '');
	define('PGV_GED_ID', 0);
}

// Set our gedcom selection as a default for the next page
$_SESSION['GEDCOM']=PGV_GEDCOM;

// The sender of the site's own mail.  An address given for the whole site (MAIL_FROM, in the container image)
// comes before the one in a tree's settings: it is the one the site's mail server accepts.
if (!empty($PGV_MAIL_FROM)) {
	$PHPGEDVIEW_EMAIL=$PGV_MAIL_FROM;
} elseif (empty($PHPGEDVIEW_EMAIL)) {
	$PHPGEDVIEW_EMAIL='phpgedview-noreply@'.preg_replace('/^www\./i', '', $_SERVER['SERVER_NAME']);
}

require PGV_ROOT.'includes/functions/functions_print.php';
require PGV_ROOT.'includes/functions/functions_rtl.php';

if ($MULTI_MEDIA) {
	require PGV_ROOT.'includes/functions/functions_mediadb.php';
}
require PGV_ROOT.'includes/functions/functions_date.php';

if (empty($PEDIGREE_GENERATIONS)) {
	$PEDIGREE_GENERATIONS=$DEFAULT_PEDIGREE_GENERATIONS;
}

/* Re-build the various language-related arrays
 *  Note:
 *  This code existed in both lang_settings_std.php and in lang_settings.php.
 *  It has been removed from both files and inserted here, where it belongs.
 */
$languages            =array();
$pgv_lang_use         =array();
$pgv_lang_self        =array();
$lang_short_cut       =array();
$lang_langcode        =array();
$pgv_language         =array();
$confighelpfile       =array();
$helptextfile         =array();
$flagsfile            =array();
$factsfile            =array();
$adminfile            =array();
$editorfile           =array();
$countryfile          =array();
$faqlistfile          =array();
$extrafile            =array();
$factsarray           =array();
$pgv_lang_name        =array();
$ALPHABET_upper       =array();
$ALPHABET_lower       =array();
$MULTI_LETTER_ALPHABET=array();
$MULTI_LETTER_EQUIV   =array();
$DICTIONARY_SORT      =array();
$COLLATION            =array();
$DATE_FORMAT_array    =array();
$TIME_FORMAT_array    =array();
$WEEK_START_array     =array();
$TEXT_DIRECTION_array =array();
$NAME_REVERSE_array   =array();

foreach ($language_settings as $key => $value) {
	if (!isset($value['pgv_lang_self']) || !isset($value['pgv_language'])) continue;
	$languages[$key]            =$value['pgv_langname'];
	$pgv_lang_use[$key]         =$value['pgv_lang_use'];
	$pgv_lang_self[$key]        =$value['pgv_lang_self'];
	$lang_short_cut[$key]       =$value['lang_short_cut'];
	$lang_langcode[$key]        =$value['langcode'];
	$pgv_language[$key]         =$value['pgv_language'];
	$confighelpfile[$key]       =$value['confighelpfile'];
	$helptextfile[$key]         =$value['helptextfile'];
	$flagsfile[$key]            =$value['flagsfile'];
	$factsfile[$key]            =$value['factsfile'];
	$adminfile[$key]            =$value['adminfile'];
	$editorfile[$key]           =$value['editorfile'];
	$countryfile[$key]          =$value['countryfile'];
	$faqlistfile[$key]          =$value['faqlistfile'];
	$extrafile[$key]            =$value['extrafile'];
	$ALPHABET_upper[$key]       =$value['ALPHABET_upper'];
	$ALPHABET_lower[$key]       =$value['ALPHABET_lower'];
	$MULTI_LETTER_ALPHABET[$key]=$value['MULTI_LETTER_ALPHABET'];
	$MULTI_LETTER_EQUIV[$key]   =$value['MULTI_LETTER_EQUIV'];
	$DICTIONARY_SORT[$key]      =$value['DICTIONARY_SORT'];
	$COLLATION[$key]            =$value['COLLATION'];
	$DATE_FORMAT_array[$key]    =$value['DATE_FORMAT'];
	$TIME_FORMAT_array[$key]    =$value['TIME_FORMAT'];
	$WEEK_START_array[$key]     =$value['WEEK_START'];
	$TEXT_DIRECTION_array[$key] =$value['TEXT_DIRECTION'];
	$NAME_REVERSE_array[$key]   =$value['NAME_REVERSE'];

	$pgv_lang["lang_name_$key"] =$value['pgv_lang_self'];
}

// -- Determine which of PGV's supported languages is topmost in the browser's language list
if ((empty($LANGUAGE) || $ENABLE_MULTI_LANGUAGE) && empty($_SESSION['CLANGUAGE']) && empty($SEARCH_SPIDER)) {
	if (isset($HTTP_ACCEPT_LANGUAGE)) {
		$browserLangPrefs = $HTTP_ACCEPT_LANGUAGE;
	} elseif (!empty($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
		$browserLangPrefs = $_SERVER['HTTP_ACCEPT_LANGUAGE'];
	} else {
		$browserLangPrefs = 'en';
	}
	// Seach list of supported languages for this Browser's preferred page languages
	$browserLangList = preg_split('/(,\s*)|(;\s*)/', $browserLangPrefs);
	if (empty($LANGUAGE)) $LANGUAGE = 'english';		// Use English if we can't match any of the browser's preferred languages
	foreach ($browserLangList as $browserLang) {
		$browserLang = ';'.strtolower(trim($browserLang));
		foreach ($pgv_lang_use as $language => $active) {
			if ($CONFIGURED && !$active) continue;	// Don't consider any language marked as "inactive"
			if (strpos(';'.$lang_langcode[$language], $browserLang) === false) continue;
			$LANGUAGE = $language;	// We have a match
			break 2;
		}
	}
}

// -- If the user's profile specifies a preference, use that
$thisUser = getUserId();
if ($thisUser) $LANGUAGE = get_user_setting($thisUser, 'language');

// -- If the user previously selected a language from the menu, use that
if (empty($SEARCH_SPIDER)) {
	if (!empty($_SESSION['CLANGUAGE'])) {
		$LANGUAGE = $_SESSION['CLANGUAGE'];
	} else {
		$_SESSION['CLANGUAGE'] = $LANGUAGE;
	}
}

// -- Finally, we'll see whether the user has now selected a preferred language from the menu
if ($ENABLE_MULTI_LANGUAGE && empty($SEARCH_SPIDER)) {
	if (was_sent_REQUEST('changelanguage') && strtolower(sent_REQUEST('changelanguage'))=='yes') {
		if (!empty(sent_REQUEST('NEWLANGUAGE')) && is_string(sent_REQUEST('NEWLANGUAGE')) && !empty($pgv_lang_use[sent_REQUEST('NEWLANGUAGE')]) && isset($pgv_language[strtolower(sent_REQUEST('NEWLANGUAGE'))])) {
			$LANGUAGE = strtolower(sent_REQUEST('NEWLANGUAGE'));
			$_SESSION['CLANGUAGE'] = $LANGUAGE;
		}
	}
}

//-- load the privacy functions
require PGV_ROOT.'includes/functions/functions_privacy.php';

// The curren't user's profile - from functions in authentication.php
define('PGV_USER_ID',           getUserId     ());
if (PGV_DB::isConnected()) {
	define('PGV_USER_NAME',         getUserName   ());
	define('PGV_USER_IS_ADMIN',     userIsAdmin   (PGV_USER_ID));
	define('PGV_USER_AUTO_ACCEPT',  userAutoAccept(PGV_USER_ID));
	define('PGV_ADMIN_USER_EXISTS', PGV_USER_IS_ADMIN     || adminUserExists());
	define('PGV_USER_GEDCOM_ADMIN', PGV_USER_IS_ADMIN     || userGedcomAdmin(PGV_USER_ID, PGV_GED_ID));
	define('PGV_USER_CAN_ACCEPT',   PGV_USER_GEDCOM_ADMIN || userCanAccept  (PGV_USER_ID, PGV_GED_ID));
	define('PGV_USER_CAN_EDIT',     PGV_USER_CAN_ACCEPT   || userCanEdit    (PGV_USER_ID, PGV_GED_ID));
	define('PGV_USER_CAN_ACCESS',   PGV_USER_CAN_EDIT     || userCanAccess  (PGV_USER_ID, PGV_GED_ID));
	define('PGV_USER_ACCESS_LEVEL', getUserAccessLevel(PGV_USER_ID, PGV_GED_ID));
	// YooperGEDView: an account may hold i123 for the record I123 (the forms for it took either): the user's own
	// record and the one their charts start from are known by the IDs the records have
	define('PGV_USER_GEDCOM_ID',    record_id_as_stored(getUserGedcomId(PGV_USER_ID, PGV_GED_ID), PGV_GED_ID));
	define('PGV_USER_ROOT_ID',      record_id_as_stored(getUserRootId  (PGV_USER_ID, PGV_GED_ID), PGV_GED_ID));
} else {
	// No DB?  Just set the basics
	define('PGV_ADMIN_USER_EXISTS', false);
}

// If we are logged in, and logout=1 has been added to the URL, log out
// YooperGEDView: only when a form sent it by POST, which carries the session's token.  From an address, any
// page on another site could sign a reader out by naming it as a picture.
if (PGV_USER_ID && safe_GET_bool('logout') && isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD']==='POST') {
	userLogout(PGV_USER_ID);
	header("Location: ".PGV_SERVER_NAME.PGV_SCRIPT_PATH);
	exit;
}

// YooperGEDView: a site may ask two-step sign-in of its administrators (SiteChoices).  One who has not set
// it up is taken to the page for it, whatever was asked for: an administrator's password alone opens nothing.
if ($REQUIRE_ADMIN_TWO_STEP && PGV_USER_ID && PGV_DB::isConnected() && PGV_USER_IS_ADMIN && PGV_SCRIPT_NAME!='twofactor.php' && twoFactorKey(PGV_USER_ID)==='') {
	header("Location: ".PGV_SERVER_NAME.PGV_SCRIPT_PATH."twofactor.php");
	exit;
}

// Load all the language variables and language-specific functions
loadLanguage($LANGUAGE, true);

// Check for page views exceeding the limit
CheckPageViews();

$show_context_help = '';
if (!empty(sent_REQUEST('show_context_help'))) $show_context_help = sent_REQUEST('show_context_help');
if (!isset($_SESSION['show_context_help'])) $_SESSION['show_context_help'] = $SHOW_CONTEXT_HELP;
if (!isset($_SESSION['pgv_user'])) $_SESSION['pgv_user'] = '';
if (isset($SHOW_CONTEXT_HELP) && $show_context_help==='yes') $_SESSION['show_context_help'] = true;
if (isset($SHOW_CONTEXT_HELP) && $show_context_help==='no') $_SESSION['show_context_help'] = false;
if (!isset($USE_THUMBS_MAIN)) $USE_THUMBS_MAIN = false;
if (PGV_SCRIPT_NAME!='editconfig_help.php') {
	if (!PGV_DB::isConnected()) {
		site_not_ready('This site cannot reach its database.');
	}
	if (!PGV_ADMIN_USER_EXISTS) {
		site_not_ready('This site has no administrator yet. Create one on the server with: bin/yooper install');
	}

	// A site with no tree yet lets nobody past the pages for adding one, signing in, and asking for a lost password.
	if (!get_gedcom_setting(PGV_GED_ID, 'imported') && !in_array(PGV_SCRIPT_NAME, array('editconfig_gedcom.php', 'help_text.php', 'editconfig_help.php', 'editgedcoms.php', 'downloadgedcom.php', 'uploadgedcom.php', 'login.php', 'login_register.php', 'admin.php', 'addnewgedcom.php', 'validategedcom.php', 'addmedia.php', 'importgedcom.php', 'client.php', 'edit_privacy.php', 'gedcheck.php', 'printlog.php', 'useradmin.php', 'export_gedcom.php', 'edit_changes.php'))) {
		header('Location: editgedcoms.php');
		exit;
	}

	if ($REQUIRE_AUTHENTICATION && !PGV_USER_ID && !in_array(PGV_SCRIPT_NAME, array('login.php', 'login_register.php', 'client.php', 'genservice.php', 'help_text.php', 'message.php'))) {
		// YooperGEDView: PhpGedView took a user name and password by Basic HTTP authentication here when the
		// address said auth=basic. There is one way to sign in: the sign-in page.
		{
			if (PGV_SCRIPT_NAME=='index.php') {
				$url='index.php?ctype=gedcom&ged='.PGV_GEDCOM;
			} else {
				$url=PGV_SCRIPT_NAME.($QUERY_STRING=='' ? '' : '?'.$QUERY_STRING);
			}
			if ($LOGIN_URL) {
				// Specify an absolute URL, as $LOGIN_URL could be anywhere
				header('Location: '.$LOGIN_URL.'?url='.urlencode(PGV_SERVER_NAME.PGV_SCRIPT_PATH.$url));
			} elseif (PGV_SCRIPT_NAME=='mediafirewall.php') {
				// A picture's address is inside the media folder. The sign-in page is not.
				header('Location: '.PGV_SCRIPT_PATH.'login.php?url=index.php');
			} else {
				header('Location: login.php?url='.urlencode($url));
			}
			exit;
		}
	}

	// -- setup session information for tree clippings cart features
	if ((!isset($_SESSION['cart'])) || (!empty($_SESSION['last_spider_name']))) { // reset cart everytime for spiders
		$_SESSION['cart'] = array();
	}
	$cart = $_SESSION['cart'];

	$_SESSION['CLANGUAGE'] = $LANGUAGE;
	if (!isset($_SESSION['timediff'])) {
		$_SESSION['timediff'] = 0;
	}

	//-- load any editing changes
	$pgv_changes = PGV_USER_CAN_EDIT ? read_changes() : array();

	if (empty($LOGIN_URL)) {
		$LOGIN_URL = 'login.php';
	}
}

//-- load the user specific theme
if (PGV_USER_ID) {
	//-- update the login time every 5 minutes
	if (!isset($_SESSION['activity_time']) || (time()-$_SESSION['activity_time'])>300) {
		userUpdateLogin(PGV_USER_ID);
		$_SESSION['activity_time'] = time();
	}

	$usertheme = get_user_setting(PGV_USER_ID, 'theme');
	if ((!empty(sent_POST('user_theme')))&&(!empty(sent_POST('oldusername')))&&(sent_POST('oldusername')==PGV_USER_ID)) $usertheme = sent_POST('user_theme');
	if ((!empty($usertheme)) && (file_exists($usertheme.'theme.php')))  {
		$THEME_DIR = $usertheme;
	}
}

if (isset($_SESSION['theme_dir'])) {
	$THEME_DIR = $_SESSION['theme_dir'];
	if (PGV_USER_ID) {
		if (get_user_setting(PGV_USER_ID, 'editaccount')=='Y') unset($_SESSION['theme_dir']);
	}
}

if (empty($THEME_DIR) || !file_exists("{$THEME_DIR}theme.php")) {
	$THEME_DIR = 'themes/standard/';
}

define('PGV_THEME_DIR', $THEME_DIR);

require PGV_THEME_DIR.'theme.php';

// Page hit counter - load after theme, as we need theme formatting
if ($SHOW_COUNTER && !$SEARCH_SPIDER) {
	require PGV_ROOT.'includes/hitcount.php';
} else {
	$hitCount='';
}

if ($Languages_Default) {            // If Languages not yet configured
	$pgv_lang_use['english'] = false;  //  disable English
	$pgv_lang_use[$LANGUAGE] = true; //  and enable according to Browser pref.
	$language_settings['english']['pgv_lang_use'] = false;
	$language_settings[$LANGUAGE]['pgv_lang_use'] = true;
}

// Characters with weak-directionality can confuse the browser's BIDI algorithm.
// Make sure that they follow the directionality of the page, not that of the
// enclosed text.
if ($TEXT_DIRECTION=='ltr') {
	define ('PGV_LPARENS', '&lrm;(');
	define ('PGV_RPARENS', ')&lrm;');
} else {
	define ('PGV_LPARENS', '&rlm;(');
	define ('PGV_RPARENS', ')&rlm;');
}

// define constants to be used when setting permissions after creating files/directories
if (substr(PHP_SAPI, 0, 3) == 'cgi') {  // cgi-mode, should only be writable by owner
	define('PGV_PERM_EXE',  0755);  // to be used on directories, php files and htaccess files
	define('PGV_PERM_FILE', 0644);  // to be used on images, text files, etc
} else { // mod_php mode, should be writable by everyone
	define('PGV_PERM_EXE',  0777);
	define('PGV_PERM_FILE', 0666);
}

// Lightbox needs custom integration in many places.  Only check for the module once.
define('PGV_USE_LIGHTBOX', !$SEARCH_SPIDER && $MULTI_MEDIA && file_exists(PGV_ROOT.'modules/lightbox.php') && is_dir(PGV_ROOT.'modules/lightbox'));

// Definitions to enable site activity tracking
if ((isset($USE_GOOGLE_ANALYTICS) && $USE_GOOGLE_ANALYTICS) && !empty($PGV_GOOGLE_ANALYTICS)) {
	// Google Analytics tracking has been enabled in PGV site configuration
	define('PGV_GOOGLE_ANALYTICS', $PGV_GOOGLE_ANALYTICS);		// This PGV site's Google Analytics account number
}
if ((isset($USE_PIWIK_ANALYTICS) && $USE_PIWIK_ANALYTICS) && !empty($PGV_PIWIK_URL) && !empty($PGV_PIWIK_SITE)) {
	// Piwik tracking has been enabled in PGV site configuration
	$temp = rtrim($PGV_PIWIK_URL, '/');
	if (strtolower(substr($temp,0,7)) == 'http://') $temp = substr($temp,7);
	else if (strtolower(substr($temp,0,8)) == 'https://') $temp = substr($temp,8);

	define('PGV_PIWIK_URL', $temp);					// The URL to the Piwik server (without the "http://" or "https://" part)
	define('PGV_PIWIK_SITE', $PGV_PIWIK_SITE);		// The number assigned by Piwik to your PGV site
}

if (isset($USE_CLUSTRMAPS_ANALYTICS) && $USE_CLUSTRMAPS_ANALYTICS) {
	// Clustrmaps tracking has been enabled in PGV site configuration
	if (!empty($PGV_CLUSTRMAPS_SITE)) define ('PGV_CLUSTRMAPS_SITE', $PGV_CLUSTRMAPS_SITE);
	else define ('PGV_CLUSTRMAPS_SITE', PGV_SERVER_NAME.PGV_SCRIPT_PATH);
	if (!empty($PGV_CLUSTRMAPS_SERVER)) define ('PGV_CLUSTRMAPS_SERVER', $PGV_CLUSTRMAPS_SERVER);
}
?>
