<?php
/**
 * Update the database schema from version 21 to version 22
 *
 * Version 22: On MySQL and MariaDB, the site's tables are InnoDB, so that a save that fails halfway is undone
 *
 * The script should assume that it can be interrupted at
 * any point, and be able to continue by re-running the script.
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

define('PGV_SCHEMA_21_22', '');

// PhpGedView made its tables MyISAM, which ignores transactions.  Each table is converted on its own and a
// converted one is not looked at again, so an interrupted run picks up where it stopped.  Not in a transaction:
// ALTER TABLE commits anyway.  Other drivers have no engine per table.
(new YooperGEDView\Database\TableEngines(PGV_DB::getPDO(), $TBLPREFIX))->convertAll();

// Update the version to indicate sucess
set_site_setting($schema_name, $next_version);
