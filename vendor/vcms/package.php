<?php
/*
This file is part of VCMS.

VCMS is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

VCMS is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with VCMS. If not, see <http://www.gnu.org/licenses/>.
*/

function createEnginePackage($srcDirectory, $tempDir, $packagesDir){
	$tempEngineDir = $tempDir. '/engine';

	if(!createDirectory($tempEngineDir)){
		return false;
	}

	foreach(array('api.php', 'index.php') as $engineFile){
		if(is_file($srcDirectory. '/' .$engineFile)){
			copy($srcDirectory. '/' .$engineFile, $tempEngineDir. '/' .$engineFile);
		} else {
			echo 'missing engine file: ' .$engineFile. '<br />';
		}
	}

	// @Deprecated
	touch($tempEngineDir. '/inc.php');

	if(!createDirectory($tempEngineDir. '/lib')){
		return false;
	}

	copyFolder($srcDirectory. '/vendor', $tempEngineDir. '/vendor');

	$currentdir = getcwd();

	if($currentdir === false || !@chdir($tempDir)){
		echo 'unable to change into directory: ' .$tempDir. '<br />';
		return false;
	}

	$tar = new \pear\Archive\Archive_Tar('../' .$packagesDir. '/engine.tar');
	$array = array('engine/api.php', 'engine/inc.php', 'engine/index.php', 'engine/lib/', 'engine/vendor/');
	$result = $tar->create($array);

	chdir($currentdir);

	if(is_dir($tempEngineDir)){
		deleteDirectory($tempEngineDir);
	}

	return $result;
}

function createModulePackage($modulesDirectory, $moduleName, $packagesDir){
	$currentdir = getcwd();

	if($currentdir === false || !@chdir($modulesDirectory)){
		echo 'unable to change into directory: ' .$modulesDirectory. '<br />';
		return false;
	}

	$tar = new \pear\Archive\Archive_Tar('../../../' .$packagesDir. '/' .$moduleName. '.tar');
	$result = $tar->create($moduleName);

	chdir($currentdir);

	return $result;
}

function createManifestJson($vcmsDirectory){
	$result = array();

	// global version
	$libGlobalFile = $vcmsDirectory. '/vendor/vcms/lib/LibGlobal.class.php';

	if(!is_file($libGlobalFile)){
		echo 'missing file: ' .$libGlobalFile. '<br />';
		return false;
	}

	require_once($libGlobalFile);

	if(!class_exists('vcms\LibGlobal')){
		echo 'class \vcms\LibGlobal not found<br />';
		return false;
	}

	/*
	* Since engine 15.12 the version is the class constant LibGlobal::VERSION, before it was
	* the instance property $version
	*/
	if(defined('vcms\LibGlobal::VERSION')){
		$result['engine'] = constant('vcms\LibGlobal::VERSION');
	} else {
		$libGlobal = new \vcms\LibGlobal();
		$result['engine'] = isset($libGlobal->version) ? $libGlobal->version : null;
	}

	/*
	* Without an engine version the clients see module updates but no engine update, and
	* modules of a newer engine would be installed into an old one
	*/
	if($result['engine'] === null){
		echo 'engine version not found in ' .$libGlobalFile. '<br />';
		return false;
	}

	// module versions
	foreach(listDirectory($vcmsDirectory. '/modules') as $module){
		$result[$module] = getModuleVersion($vcmsDirectory, $module);
	}

	ksort($result);

	$json = json_encode($result);

	if($json === false){
		echo 'unable to encode manifest.json<br />';
		return false;
	}

	/*
	* write manifest
	*/
	return writeFile('manifest.json', $json);
}

function createVendorHtaccess(){
	return writeFile('vendor/.htaccess', 'deny from all');
}

function writeFile($filename, $contents){
	$handle = fopen($filename, 'w');

	if($handle === false){
		echo 'unable to open file for writing: ' .$filename. '<br />';
		return false;
	}

	$result = fwrite($handle, $contents);
	fclose($handle);

	return $result !== false;
}

/*
* Returns the entries of a directory without '.' and '..'. Returns an empty
* array when the directory can not be read, so that callers never pass false
* into array functions.
*/
function listDirectory($directory){
	if(!is_dir($directory)){
		return array();
	}

	$files = scandir($directory);

	if($files === false){
		echo 'unable to read directory: ' .$directory. '<br />';
		return array();
	}

	return array_values(array_diff($files, array('..', '.')));
}

function createDirectory($directory){
	if(is_dir($directory)){
		return true;
	}

	if(!@mkdir($directory, 0777, true) && !is_dir($directory)){
		echo 'unable to create directory: ' .$directory. '<br />';
		return false;
	}

	return true;
}

function cleanDirectory($directory){
	foreach(listDirectory($directory) as $file){
		if(is_file($directory. '/' .$file)){
			if(substr($file, 0, 1) == '.'){
				unlink($directory. '/' .$file);
			}
		}

		if(is_dir($directory. '/' .$file)){
			cleanDirectory($directory. '/' .$file);
		}
	}
}

function deleteDirectory($directory){
	if(!is_dir($directory)){
		return;
	}

	foreach(listDirectory($directory) as $file){
		if(is_dir($directory. '/' .$file)){
			deleteDirectory($directory. '/' .$file);
		} elseif(is_file($directory. '/' .$file)){
			unlink($directory. '/' .$file);
		}
	}

	if(is_dir($directory)){
		rmdir($directory);
	}
}

function copyFolder($source, $dest){
	if(!createDirectory($dest)){
		return false;
	}

	foreach(listDirectory($source) as $file){
		if(is_dir($source. '/' .$file)){
			copyFolder($source. '/' .$file, $dest. '/' .$file);
		} else {
			copy($source. '/' .$file, $dest. '/' .$file);
		}
	}

	return true;
}

function getModuleVersion($vcmsDir, $moduleName){
	$manifest = $vcmsDir. '/modules/' .$moduleName. '/module.json';

	if(!is_file($manifest)){
		return null;
	}

	$jsonFileContents = file_get_contents($manifest);

	if($jsonFileContents === false){
		return null;
	}

	$json = json_decode($jsonFileContents, true);

	if(!is_array($json) || !isset($json['version'])){
		return null;
	}

	return $json['version'];
}
