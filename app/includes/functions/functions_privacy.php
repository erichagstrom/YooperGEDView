<?php
/**
* Privacy Functions
*
* See http://www.phpgedview.net/privacy.php for more information on privacy in PhpGedView
*
* phpGedView: Genealogy Viewer
* Copyright (C) 2002 to 2011 PGV Development Team.  All rights reserved.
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
* @version $Id: functions_privacy.php 7064 2011-10-03 02:05:28Z canajun2eh $
* @package PhpGedView
* @subpackage Privacy
*/

if (!defined('PGV_PHPGEDVIEW')) {
	header('HTTP/1.0 403 Forbidden');
	exit;
}

define('PGV_FUNCTIONS_PRIVACY_PHP', '');

if ($USE_RELATIONSHIP_PRIVACY) {
	/**
	* store relationship paths in a cache
	*
	* the <var>$NODE_CACHE</var> is an array of nodes that have been previously checked
	* by the relationship calculator.  This cache greatly speed up the relationship privacy
	* checking on charts as many relationships on charts are in the same relationship path.
	*
	* See the documentation for the get_relationship() function in the functions.php file.
	*/
	$NODE_CACHE = array();
}

/**
 * Who is asking, for the rules below.
 *
 * YooperGEDView: each rule worked this out in its own first lines.  It is the user who is signed in, unless a
 * download is being made as another kind of user would see the tree: createTempUser() then leaves that user
 * in the session.
 *
 * @return \YooperGEDView\Privacy\Viewer
 */
function privacy_viewer() {
	static $signed_in=null;

	if (getUserId()==PGV_USER_ID) {
		if ($signed_in===null) {
			$signed_in=new \YooperGEDView\Privacy\Viewer((int)PGV_GED_ID, (string)PGV_USER_NAME, (int)PGV_USER_ACCESS_LEVEL, (bool)PGV_USER_GEDCOM_ADMIN, (bool)PGV_USER_CAN_ACCESS, (string)PGV_USER_GEDCOM_ID);
		}
		return $signed_in;
	}
	return new \YooperGEDView\Privacy\Viewer((int)$_SESSION["pgv_GED_ID"], (string)$_SESSION["pgv_USER_NAME"], (int)$_SESSION["pgv_USER_ACCESS_LEVEL"], (bool)$_SESSION["pgv_USER_GEDCOM_ADMIN"], (bool)$_SESSION["pgv_USER_CAN_ACCESS"], (string)$_SESSION["pgv_USER_GEDCOM_ID"]);
}

//-- allow users to overide functions in privacy file
if (!function_exists("is_dead")) {
/**
* check if a person is dead
*
* this function will read a person's gedcom record and try to determine whether the person is
* dead or not.  It checks several parameters to determine death status in the following order:
* 1. a DEAT record returns dead
* 2. a BIRT record less than <var>$MAX_ALIVE_AGE</var> returns alive
* 3. Any date in the record that would make them older than <var>$MAX_ALIVE_AGE</var>
* 4. A date in the parents record that makes the parents older than <var>$MAX_ALIVE_AGE</var>+40
* 5. A marriage record with a date greater than <var>$MAX_ALIVE_AGE</var>-10
* 6. A date in the spouse record greater than <var>$MAX_ALIVE_AGE</var>
* 7. A date in the children's record that is greater than <var>$MAX_ALIVE_AGE</var>-10
* 8. A date in the grand children's record that is greater than <var>$MAX_ALIVE_AGE</var>-30
*
* This function should only be called once per individual.  In index mode this is called during
* the Gedcom import.  In MySQL mode this is called the first time the individual is accessed
* and then the database table is updated.
* @author John Finlay (yalnifj)
* @param string $indirec the raw gedcom record
* @return bool true if dead false if alive
*/
function is_dead($indirec, $current_year='', $import=false, $sitemap=false) {
	global $CHECK_CHILD_DATES, $MAX_ALIVE_AGE, $GEDCOM;
	$ged_id=get_id_from_gedcom($GEDCOM);

	if (preg_match('/^0 @('.PGV_REGEX_XREF.')@ INDI/', (string)$indirec, $match)) {
		$pid=$match[1];
	} else {
		return false;
	}

	// YooperGEDView: the rule itself is YooperGEDView\Privacy\AliveOrDead, which has the unit tests.  What
	// is left here is what the rule is handed (the tree's records, the date parser, the settings) and
	// what is done with its answer: kept in the database, unless a sitemap asks.
	$rule=new \YooperGEDView\Privacy\AliveOrDead(
		function ($id) use ($ged_id) { return (string)find_person_record($id, $ged_id); },
		function ($id) use ($ged_id) { return (string)find_family_record($id, $ged_id); },
		function ($id) { $parents=find_parents($id); return $parents ? $parents : null; },
		function ($text) { $date=new GedcomDate($text); return $date->isOK() ? (int)$date->gregorianYear() : null; }
	);
	// The year may be set by the caller, for countries where a death does not become public at once; a
	// death without a date is then not enough.
	$dead=$rule->isDead((string)$indirec, $pid, (int)(empty($current_year) ? date('Y') : $current_year), (int)$MAX_ALIVE_AGE, empty($current_year), (bool)$import, (bool)$CHECK_CHILD_DATES);
	//-- during import we can't check child dates
	if ($dead===null) {
		return -1;
	}
	if (!$sitemap) {
		return update_isdead($pid, PGV_GED_ID, $dead);
	} else {
		return $dead;
	}
}
}

//-- allow users to overide functions in privacy file
if (!function_exists("displayDetailsById")) {

/**
 * The rules for whether a record is shown, for who is asking now and the tree that is asked about.
 *
 * YooperGEDView: the rules themselves are YooperGEDView\Privacy\RecordPrivacy, which has the unit tests.
 * What is here is what they are handed: the tree's settings, who is asking, and a way to ask the tree.
 * One is kept for each viewer and tree, because it remembers its answers; it is made again if the tree's
 * settings were changed since.
 *
 * @return \YooperGEDView\Privacy\RecordPrivacy
 */
function privacy_of_records() {
	global $GEDCOM, $HIDE_LIVE_PEOPLE;
	static $rules=array();

	$viewer=privacy_viewer();
	$ged_id=get_id_from_gedcom($GEDCOM);
	$settings=get_privacy_settings($ged_id);
	$key=$viewer->key."\0".$GEDCOM;
	if (!isset($rules[$key]) || !$rules[$key]->isFor($settings, (bool)$HIDE_LIVE_PEOPLE)) {
		$tree=new class($ged_id) implements \YooperGEDView\Privacy\Tree {
			private $ged_id;
			public function __construct($ged_id) { $this->ged_id=$ged_id; }
			public function record(string $id): string { return (string)find_gedcom_record($id, $this->ged_id); }
			public function person(string $id): string { return (string)find_person_record($id, $this->ged_id); }
			public function source(string $id): string { return (string)find_source_record($id, $this->ged_id); }
			public function parents(string $family): ?array { $parents=find_parents($family); return $parents ? $parents : null; }
			public function recordsWithMedia(string $media): array { return (array)get_media_relations($media); }
			public function recordsWithNote(string $note): array {
				global $TBLPREFIX;
				return PGV_DB::prepare("SELECT l_from FROM `{$TBLPREFIX}link` WHERE l_to=? AND l_file=?")->execute(array($note, $this->ged_id))->fetchOneColumn();
			}
			public function isDead(string $record, bool $keep): bool { return (bool)is_dead($record, "", false, !$keep); }
			public function related(string $from, string $to, bool $byMarriage, int $steps): bool { return get_relationship($from, $to, $byMarriage, $steps)!==false; }
			public function relationChoice(string $name): string { return (string)get_user_setting(PGV_USER_ID, $name); }
		};
		$rules[$key]=new \YooperGEDView\Privacy\RecordPrivacy($settings, (bool)$HIDE_LIVE_PEOPLE, $viewer, $tree, (int)date("Y"));
	}
	return $rules[$key];
}


/**
* check if details for a GEDCOM XRef ID should be shown
*
* This function uses the settings in the global variables above to determine if the current user
* has sufficient privileges to access the GEDCOM resource.
*
* @author yalnifj
* @param string $pid the GEDCOM XRef ID for the entity to check privacy settings for
* @param string $type the GEDCOM type represented by the $pid.  This setting is used so that
* different gedcom types can be handled slightly different. (ie. a source cannot be dead)
* The possible values of $type are:
* - "INDI" record is an individual
* - "FAM" record is a family
* - "SOUR" record is a source
*          - "REPO" record is a repository
* @return boolean return true to show the persons details, return false to keep them private
*/
function displayDetailsById($pid, $type = "INDI", $sitemap = false) {
	global $PRIVACY_CHECKS;

	$rules=privacy_of_records();
	$decided=$rules->decided();
	$shown=$rules->showsDetails((string)$pid, (string)$type, (bool)$sitemap);
	//-- keep a count of how many times we have checked for privacy
	$PRIVACY_CHECKS=(isset($PRIVACY_CHECKS) ? $PRIVACY_CHECKS : 0)+$rules->decided()-$decided;
	return $shown;
}
}

//-- allow users to overide functions in privacy file
if (!function_exists("showLivingNameById")) {
/**
* check if the name for a GEDCOM XRef ID should be shown
*
* This function uses the settings in the global variables above to determine if the current user
* has sufficient privileges to access the GEDCOM resource.  It first checks the
* <var>$SHOW_LIVING_NAMES</var> variable to see if names are shown to the public.  If they are
* then this function will always return true.  If the name is hidden then all relationships
* connected with the individual are also hidden such that arriving at this record results in a dead
* end.
*
* @author yalnifj
* @param string $pid the GEDCOM XRef ID for the entity to check privacy settings for
* @return boolean return true to show the person's name, return false to keep it private
*/
function showLivingNameById($pid) {
	return privacy_of_records()->showsName((string)$pid);
}
}

//-- allow users to overide functions in privacy file
if (!function_exists("showFact")) {
/**
* check if the given GEDCOM fact for the given individual, family, or source XRef ID should be shown
*
* This function uses the settings in the global variables above to determine if the current user
* has sufficient privileges to access the GEDCOM resource.  It first checks the $global_facts array
* for admin override settings for the fact.
*
* @author yalnifj
* @param string $fact the GEDCOM fact tag to check the privacy settings
* @param string $pid the GEDCOM XRef ID for the entity to check privacy settings
* @return boolean return true to show the fact, return false to keep it private
*/
function showFact($fact, $pid, $type='INDI') {
	global $GEDCOM;
	global $global_facts, $person_facts, $SHOW_SOURCES;

	$viewer=privacy_viewer(); // YooperGEDView: who is asking, from one place
	$pgv_USER_ACCESS_LEVEL=$viewer->accessLevel;

	//-- first check the global facts array
	if (isset($global_facts[$fact]["show"])) {
		if ($pgv_USER_ACCESS_LEVEL>$global_facts[$fact]["show"])
			return false;
	}
	//-- check the person facts array
	if (isset($person_facts[$pid][$fact]["show"])) {
		if ($pgv_USER_ACCESS_LEVEL>$person_facts[$pid][$fact]["show"])
			return false;
	}
	if ($fact=="SOUR") {
		if ($SHOW_SOURCES<$pgv_USER_ACCESS_LEVEL)
			return false;
	}
	if ($fact!="NAME") {
		return displayDetailsById($pid, $type);
	} else {
		if (!displayDetailsById($pid, $type))
			return showLivingNameById($pid);
		else
			return true;
	}
}
}

//-- allow users to overide functions in privacy file
if (!function_exists("showFactDetails")) {
/**
* check if the details of given GEDCOM fact for the given individual, family, or source XRef ID should be shown
*
* This function uses the settings in the global variables above to determine if the current user
* has sufficient privileges to access the GEDCOM resource.  It first checks the $global_facts array
* for admin override settings for the fact.
*
* @author yalnifj
* @param string $fact the GEDCOM fact tag to check the privacy settings
* @param string $pid the GEDCOM XRef ID for the entity to check privacy settings
* @return boolean return true to show the fact details, return false to keep it private
*/
function showFactDetails($fact, $pid) {
	global $GEDCOM;
	global $global_facts, $person_facts;

	$viewer=privacy_viewer(); // YooperGEDView: who is asking, from one place
	$pgv_USER_ACCESS_LEVEL=$viewer->accessLevel;

	//-- first check the global facts array
	if (isset($global_facts[$fact]["details"])) {
		if ($pgv_USER_ACCESS_LEVEL>$global_facts[$fact]["details"]) return false;
	}
	//-- check the person facts array
	if (isset($person_facts[$pid][$fact]["details"])) {
		if ($pgv_USER_ACCESS_LEVEL>$person_facts[$pid][$fact]["details"]) return false;
	}

	return showFact($fact, $pid);
}
}

/**
* remove all private information from a gedcom record
*
* this function will analyze and gedcom record and privatize it by removing all private
* information that should be hidden from the user trying to access it.
* @param string $gedrec the raw gedcom record to privatize
* @return string the privatized gedcom record
*/
function privatize_gedcom($gedrec) {
	global $pgv_lang, $factarray, $GEDCOM, $SHOW_PRIVATE_RELATIONSHIPS, $pgv_private_records;
	global $global_facts, $person_facts;

	if (preg_match('/^0 @('.PGV_REGEX_XREF.')@ ('.PGV_REGEX_TAG.')(.*)/', (string)$gedrec, $match)) {
		$gid = $match[1];
		$type = $match[2];
		$data = $match[3];
		if (displayDetailsById($gid, $type)) {
			// The record is not private, but the individual facts may be.
			if (
				!strpos($gedrec, "\n2 RESN") &&
				!isset($person_facts[$gid]) &&
				!preg_match('/\n1 (?:'.implode('|', array_keys($global_facts)).')/', $gedrec) &&
				!preg_match('/\n2 TYPE (?:'.implode('|', array_keys($global_facts)).')/', $gedrec)
			) {
				// Nothing to indicate fact privacy needed
				return $gedrec;
			}

			$newrec="0 @{$gid}@ {$type}{$data}";
			$private_record='';
			// Check each of the sub facts for access
			if (preg_match_all('/\n1 ('.PGV_REGEX_TAG.').*(?:\n[2-9].*)*/', $gedrec, $matches, PREG_SET_ORDER)) {
				foreach ($matches as $match) {
					if (($match[1]=='FACT' || $match[1]=='EVEN') && preg_match('/\n2 TYPE (\w+)/', $match[0], $tmatch) && array_key_exists($tmatch[1], $factarray)) {
						$tag=$tmatch[1];
					} else {
						$tag=$match[1];
					}
					if (!FactViewRestricted($gid, $match[0]) && showFact($tag, $gid) && showFactDetails($tag, $gid)) {
						$newrec.=$match[0];
					} else {
						$private_record.=$match[0];
					}
				}
			}
			// Store the private data, so we can add it back in after an edit.
			$pgv_private_records[$gid]=$private_record;
			return $newrec;
		} else {
			// The whole record is private - although there are a few things we need to show.
			switch($type) {
			case 'INDI':
				$newrec="0 @{$gid}@ INDI";
				if (showLivingNameById($gid)) {
					// Show all the NAME tags, including subtags
					if (preg_match_all('/\n1 (NAME|_HNM).*(\n[2-9].*)*/', $gedrec, $matches, PREG_SET_ORDER)) {
						foreach ($matches as $match) {
							$newrec.=$match[0];
						}
					}
				} else {
					$newrec.="\n1 NAME {$pgv_lang['private']}";
				}
				// Just show the 1 FAMC/FAMS tag, not any subtags, which may contain private data
				if (preg_match_all('/\n1 FAM[CS] @('.PGV_REGEX_XREF.')@/', $gedrec, $matches, PREG_SET_ORDER)) {
					foreach ($matches as $match) {
						if ($SHOW_PRIVATE_RELATIONSHIPS || displayDetailsById($match[1], 'FAM')) {
							$newrec.=$match[0];
						}
					}
				}
				// Don't privatize sex
				if (preg_match('/\n1 SEX [MFU]/', $gedrec, $match)) {
					$newrec.=$match[0];
				}
				$newrec .= "\n1 NOTE {$pgv_lang['person_private']}";
				break;
			case 'FAM':
				$newrec="0 @{$gid}@ FAM";
				// Just show the 1 CHIL/HUSB/WIFE tag, not any subtags, which may contain private data
				if (preg_match_all('/\n1 (CHIL|HUSB|WIFE) @('.PGV_REGEX_XREF.')@/', $gedrec, $matches, PREG_SET_ORDER)) {
					foreach ($matches as $match) {
						if ($SHOW_PRIVATE_RELATIONSHIPS || displayDetailsById($match[1], 'INDI')) {
							$newrec.=$match[0];
						}
					}
				}
				$newrec .= "\n1 NOTE {$pgv_lang['family_private']}";
				break;
			case 'SOUR':
				$newrec="0 @{$gid}@ SOUR\n1 TITL {$pgv_lang['private']}";
				break;
			case 'OBJE':
				$newrec="0 @{$gid}@ OBJE\n1 NOTE {$pgv_lang['media_private']}";
				break;
			default:
				$newrec="0 @{$gid}@ {$type}\n1 NOTE {$pgv_lang['private']}";
			}
			return $newrec;
		}
	} else {
		// Invalid gedcom record, so nothing to privatize.
		return $gedrec;
	}
}

function get_last_private_data($gid) {
	global $pgv_private_records;

	if (!isset($pgv_private_records[$gid])) return false;
	return $pgv_private_records[$gid];
}

/**
* get current user's access level
*
* checks the current user and returns their privacy access level
* @return int their access level
*/
function getUserAccessLevel($user_id=PGV_USER_ID, $ged_id=PGV_GED_ID) {
	global $PRIV_PUBLIC, $PRIV_NONE, $PRIV_USER;

	if ($user_id) {
		if (userGedcomAdmin($user_id, $ged_id)) {
			return $PRIV_NONE;
		} else {
			if (userCanAccess($user_id, $ged_id)) {
				return $PRIV_USER;
			} else {
				return $PRIV_PUBLIC;
			}
		}
	} else {
		return $PRIV_PUBLIC;
	}
}

/**
* Check fact record for editing restrictions
*
* Checks if the user is allowed to change fact information,
* based on the existence of the RESN tag in the fact record.
*
* @return int Allowed or not allowed
*/
function FactEditRestricted($pid, $factrec) {
	if (PGV_USER_GEDCOM_ADMIN) {
		return false;
	}

	if (preg_match("/2 RESN (.*)/", $factrec, $match)) {
		$match[1] = strtolower(trim($match[1]));
		if ($match[1] == "privacy" || $match[1]=="locked") {
			$myindi=PGV_USER_GEDCOM_ID;
			if ($myindi == $pid) {
				return false;
			}
			if (gedcom_record_type($pid, PGV_GED_ID)=='FAM') {
				$famrec = find_family_record($pid, PGV_GED_ID);
				$parents = find_parents_in_record($famrec);
				// YooperGEDView: a user who is nobody in the tree is not the parent the family lacks
				if ($myindi && ($myindi == $parents["HUSB"] || $myindi == $parents["WIFE"])) {
					return false;
				}
			}
			return true;
		}
	}
	return false;
}

/**
* Check fact record for viewing restrictions
*
* Checks if the user is allowed to view fact information,
* based on the existence of the RESN tag in the fact record.
*
* @return int Allowed or not allowed
*/
function FactViewRestricted($pid, $factrec) {
	$viewer=privacy_viewer(); // YooperGEDView: who is asking, from one place
	$pgv_GED_ID=$viewer->treeId;
	$pgv_USER_GEDCOM_ADMIN=$viewer->treeAdministrator;
	$pgv_USER_GEDCOM_ID=$viewer->ownRecord;

	if ($pgv_USER_GEDCOM_ADMIN) {
		return false;
	}

	if (preg_match('/2 RESN (.*)/', $factrec, $match)) {
		$match[1] = strtolower(trim($match[1]));
		if ($match[1] == 'confidential') {
			return true;
		}
		if ($match[1] == 'privacy') {
			$myindi=$pgv_USER_GEDCOM_ID;
			if ($myindi == $pid) {
				return false;
			}
			if (gedcom_record_type($pid, $pgv_GED_ID)=='FAM') {
				$famrec = find_family_record($pid, $pgv_GED_ID);
				$parents = find_parents_in_record($famrec);
				// YooperGEDView: a visitor is nobody in the tree, and so not the parent the family lacks
				if ($myindi && ($myindi == $parents['WIFE'] || $myindi == $parents['HUSB'])) {
					return false;
				}
			}
			return true;
		}
	}
	return false;
}

?>
