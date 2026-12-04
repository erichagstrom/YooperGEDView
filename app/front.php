<?php
/**
 * The one door: the web server sends every request for a page here, and this runs the page that was asked for.
 * Which pages there are is a list (YooperGEDView\Http\Routes); anything else is not found.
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

require_once __DIR__.'/../vendor/autoload.php';

// The inherited pages find their files from the folder they are in
chdir(__DIR__);

// A page runs in the scope it is started from, and takes any variable it finds there for its own.  So this
// file has none: the page is found inside a function, and only its file name comes out.
require (static function () {
	$route=(new \YooperGEDView\Http\Routes())->resolve(
		isset($_SERVER['REQUEST_URI']) ? (string)$_SERVER['REQUEST_URI'] : '/',
		isset($_SERVER['SCRIPT_NAME']) ? (string)$_SERVER['SCRIPT_NAME'] : ''
	);
	if ($route===null) {
		header('HTTP/1.0 404 Not Found');
		header('Content-Type: text/plain; charset=UTF-8');
		echo 'There is no such page.';
		exit;
	}
	// The pages work out where the site is from the name of the running script: they are given their own
	$_SERVER['SCRIPT_NAME']=$route['scriptName'];
	$_SERVER['PHP_SELF']=$route['scriptName'];
	$_SERVER['SCRIPT_FILENAME']=__DIR__.'/'.$route['page'];
	return __DIR__.'/'.$route['page'];
})();
