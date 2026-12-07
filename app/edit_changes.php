<?php
/**
 * Interface to review/accept/reject changes made by editing online.
 *
 * phpGedView: Genealogy Viewer
 * Copyright (C) 2002 to 2009  PGV Development Team.  All rights reserved.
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
 * @subpackage Edit
 * @version $Id: edit_changes.php 6879 2010-01-30 11:35:46Z fisharebest $
 */

define('PGV_SCRIPT_NAME', 'edit_changes.php');
require './config.php';
require PGV_ROOT.'includes/functions/functions_edit.php';

// YooperGEDView: who may ask for this page is decided before it runs, from the table of what each page needs
// (YooperGEDView\Http\Access, called at the end of session.php).  The page had a check of its own here.

$pgv_changes = read_changes();

// YooperGEDView: an edit is accepted or taken back only when a form sent it, which carries the session's
// token.  An address that names such an action shows the list and does nothing.
$action=safe_POST('action', array('undo', 'accept', 'undoall', 'acceptall'));
$cid   =safe_POST('cid');
$index =safe_POST('index');
$ged   =safe_POST('ged');

/**
 * YooperGEDView: a button that sends one action of this page by POST, where there was a link.
 *
 * @param array<string,string> $fields
 */
function edit_changes_button($fields, $label, $confirm='') {
	$html='<form method="post" action="edit_changes.php" style="display:inline;"';
	if ($confirm!='') {
		$html.=' onsubmit="return confirm(\''.htmlspecialchars(addslashes($confirm), ENT_QUOTES, 'UTF-8').'\');"';
	}
	$html.='>';
	foreach ($fields as $name=>$value) {
		$html.='<input type="hidden" name="'.$name.'" value="'.htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8').'" />';
	}
	return $html.'<input type="submit" value="'.htmlspecialchars($label, ENT_QUOTES, 'UTF-8').'" /></form>';
}

/**
 * YooperGEDView: says which edits could not be accepted and are still pending, and logs why.
 *
 * @param list<string> $cids
 */
function edit_changes_not_accepted($cids, Throwable $error) {
	global $pgv_changes;

	$records=array();
	foreach ($cids as $cid) {
		$records[]=htmlspecialchars(isset($pgv_changes[$cid][0]['gid']) ? $pgv_changes[$cid][0]['gid'] : $cid, ENT_QUOTES, 'UTF-8');
	}
	AddToLog('Edits not accepted ('.implode(', ', $cids).'): '.$error->getMessage());
	echo '<p class="error">Not accepted, and still waiting: ', implode(', ', $records), '. Nothing of ', count($records)==1 ? 'this edit' : 'these edits', ' was saved; the reason is in the site\'s log.</p>';
}

print_simple_header($pgv_lang['review_changes']);
?>
<script language="JavaScript" type="text/javascript">
<!--
	function show_gedcom_record(xref) {
		var recwin = window.open("gedrecord.php?fromfile=1&pid="+xref, "_blank", "top=50, left=50, width=600, height=400, scrollbars=1, scrollable=1, resizable=1");
	}
	function showchanges() {
		window.location = '<?php echo PGV_SCRIPT_NAME; ?>';
	}

	function show_diff(diffurl) {
		window.opener.location = diffurl;
		return false;
	}
//-->
</script>
<?php
echo '<div class="center"><span class="subheaders">', $pgv_lang['review_changes'], '</span><br /><br />';

switch ($action) {
case 'undo':
	if (undo_change($cid, $index)) {
		echo '<b>', $pgv_lang['undo_successful'], '</b>';
	}
	break;
case 'accept':
	// YooperGEDView: an edit that cannot be saved stays pending, and the page says so.
	try {
		$accepted=accept_changes($cid);
	} catch (Throwable $error) {
		$accepted=false;
		edit_changes_not_accepted(array($cid), $error);
	}
	if ($accepted) {
		echo '<b>', $pgv_lang['accept_successful'], '</b>';
	}
	break;
case 'undoall':
	//-- alert that we only want to save the file and changes once
	$manual_save = true;
	foreach ($pgv_changes as $cid=>$changes) {
		if ($changes[0]['gedcom']==$ged) {
			undo_change($cid, 0);
		}
	}
	write_changes();
	$manual_save = false;
	echo '<b>', $pgv_lang['undo_successful'], '</b>';
	break;
case 'acceptall':
	//-- only save the file and changes once
	$manual_save = true;
	$not_accepted = array();
	foreach ($pgv_changes as $cid=>$changes) {
		if ($changes[0]['gedcom']==$ged) {
			// YooperGEDView: an edit that cannot be saved stays pending and is named; the others go through.
			try {
				accept_changes($cid);
			} catch (Throwable $error) {
				$not_accepted[$cid]=$error;
			}
		}
	}
	write_changes();
	$manual_save = false;
	if ($SYNC_GEDCOM_FILE) {
		write_file();
	}
	if ($not_accepted) {
		edit_changes_not_accepted(array_keys($not_accepted), reset($not_accepted));
	}
	echo '<b>', $pgv_lang['accept_successful'], '</b>';
	break;
}

if (empty($pgv_changes)) {
	echo '<br /><br /><b>', $pgv_lang['no_changes'], '</b>';
} else {
	$output = '<br /><br /><table class="list_table"><tr><td class="list_value '.$TEXT_DIRECTION.'">';
	$changedgedcoms = array();
	foreach ($pgv_changes as $cid=>$changes) {
		foreach ($changes as $i=>$change) {
			if ($i==0) {
				$changedgedcoms[$change['gedcom']] = true;
				$GEDCOM=$change['gedcom'];

				$record=GedcomRecord::getInstance($change['gid']);
				$output.='<b>'.PrintReady($record->getFullName()).'</b> '.getLRM().'('.$record->getXref().')'.getLRM().'<br />';
				$output.='<a href="javascript:;" onclick="return show_diff(\''.encode_url($record->getLinkUrl().'&show_changes=yes').'\');">'.$pgv_lang['view_change_diff'].'</a> | ';
				$output.="<a href=\"javascript:show_gedcom_record('".$change['gid']."');\">".$pgv_lang['view_gedcom']."</a> | ";
				$output.="<a href=\"javascript:;\" onclick=\"return edit_raw('".$change['gid']."');\">".$pgv_lang['edit_raw']."</a><br />";
				$output.='<div class="indent">';
				$output.=$pgv_lang['changes_occurred'].'<br />';
				$output.='<table class="list_table"><tr>';
				$output.='<td class="list_label">'.$pgv_lang['accept'].'</td>';
				$output.='<td class="list_label">'.$pgv_lang['type'].'</td>';
				$output.='<td class="list_label">'.$pgv_lang['username'].'</td>';
				$output.='<td class="list_label">'.$pgv_lang['date'].'</td>';
				$output.='<td class="list_label">GEDCOM</td>';
				$output.='<td class="list_label">'.$pgv_lang['undo'].'</td>';
				$output.='</tr>';
			}
			if ($i==count($changes)-1) {
				$output .= "<td class=\"list_value $TEXT_DIRECTION\">".edit_changes_button(array('action'=>'accept', 'cid'=>$cid), $pgv_lang['accept'])."</td>";
			} else {
				$output .= "<td class=\"list_value $TEXT_DIRECTION\">&nbsp;</td>";
			}
			$output .= "<td class=\"list_value $TEXT_DIRECTION\"><b>".$pgv_lang[$change['type']]."</b></td>";
			$output .= "<td class=\"list_value $TEXT_DIRECTION\"><a href=\"javascript:;\" onclick=\"return reply('".$change['user']."', '".$pgv_lang['review_changes']."')\" alt=\"".$pgv_lang['message']."\">";
			if ($user_id=get_user_id($change['user'])) {
				$output.=PrintReady(getUserFullName($user_id));
			}
 			$output .= PrintReady("&nbsp;(".$change['user'].")")."</a></td>";
 			$output .= "<td class=\"list_value $TEXT_DIRECTION\">".format_timestamp($change['time'])."</td>";
			$output .= "<td class=\"list_value $TEXT_DIRECTION\">".$change['gedcom']."</td>";
			if ($i==count($changes)-1) {
				$output .= "<td class=\"list_value $TEXT_DIRECTION\">".edit_changes_button(array('action'=>'undo', 'cid'=>$cid, 'index'=>$i), $pgv_lang['undo'])."</td>";
			} else {
				$output .= "<td class=\"list_value $TEXT_DIRECTION\">&nbsp;</td>";
			}
			$output.='</tr>';
			if ($i==count($changes)-1) {
				$output.='</table></div><br />';
			}
		}
	}
	$output .= "</td></tr></table>";

	//-- Now for the global Action bar:
	$output2 = "<br /><table class=\"list_table\">";
	// Row 1 column 1: title "Accept all"
	$output2 .= "<tr><td class=\"list_label\">".$pgv_lang['accept_all']."</td>";
	// Row 1 column 2: separator
	$output2 .= "<td class=\"list_label width25\">&nbsp;</td>";
	// Row 1 column 3: title "Undo all"
	$output2 .= "<td class=\"list_label\">".$pgv_lang['undo_all']."</td></tr>";

	// Row 2 column 1: action "Accept all"
	$output2 .= "<tr><td class=\"list_value\">";
	$count = 0;
	foreach ($changedgedcoms as $ged=>$value) {
		if ($count!=0) $output2.="<br /><br />";
		$output2 .= edit_changes_button(array('action'=>'acceptall', 'ged'=>$ged), "$ged - ".$pgv_lang['accept_all']);
		$count ++;
	}
	$output2 .= "</td>";
	// Row 2 column 2: separator
	$output2 .= "<td class=\"list_value width25\">&nbsp;</td>";
	// Row 2 column 3: action "Undo all"
	$output2 .= "<td class=\"list_value\">";
	$count = 0;
	foreach ($changedgedcoms as $ged=>$value) {
		if ($count!=0) $output2.="<br /><br />";
		$output2 .= edit_changes_button(array('action'=>'undoall', 'ged'=>$ged), "$ged - ".$pgv_lang['undo_all'], $pgv_lang['undo_all_confirm']);
		$count ++;
	}
	$output2 .= '</td></tr></table>';

	echo '<center>', $pgv_lang['accept_gedcom'], '<br />', $output2, $output, $output2, '</center>';
}

echo '</div>';

echo "<br /><br /><center><a href=\"javascript:;\" onclick=\"if (window.opener.showchanges) window.opener.showchanges(); window.close();\">", $pgv_lang['close_window'], '</a><br /></center>';
print_simple_footer();
?>
