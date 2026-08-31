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

// authentication ----------------------------------------------

/*
* The update script deletes and regenerates the packages directory and
* downloads code from GitHub, so it must not be callable by anyone. Access is
* granted with a shared secret token stored in the non-versioned file
* ../.vcms_repo_update_token (in the parent directory, outside the web root),
* passed as the query parameter 'auth', e.g.:
*
*   update.php?auth=YOUR_TOKEN
*/

$updateTokenFile = '../vcms_repo_token';
$submittedToken = isset($_GET['auth']) ? $_GET['auth'] : '';

if(!is_file($updateTokenFile)){
	http_response_code(500);
	exit('missing update token file: ' .$updateTokenFile. '<br />');
}

$expectedToken = trim(file_get_contents($updateTokenFile));

if($expectedToken === '' || !hash_equals($expectedToken, $submittedToken)){
	http_response_code(403);
	exit('forbidden<br />');
}


$gitHubURL = 'https://github.com/uwol/vcms/archive/main.zip';
$dirInZip = 'vcms-main';

$tempDir = './temp';
$packagesDir = 'packages';
$vcmsZipPath = $tempDir. '/verbindungscms.zip';
$vcmsUnzippedPath = $tempDir. '/' .$dirInZip;


require_once('vendor/vcms/package.php');
require_once('vendor/pear/autoload.php');


// clean up ----------------------------------------------

echo 'deleting directory packages<br />';
deleteDirectory($packagesDir);

echo 'deleting directory temp<br />';
deleteDirectory($tempDir);


// prepare ----------------------------------------------

/*
* create directories
*/
if(!createDirectory($packagesDir) || !createDirectory($tempDir)){
	exit(1);
}

/*
* download current VCMS from GitHub
*/
$fp = fopen($vcmsZipPath, 'w');

if($fp === false){
	exit('unable to open file for writing: ' .$vcmsZipPath. '<br />');
}

$ch = curl_init($gitHubURL);

if($ch === false){
	fclose($fp);
	exit('unable to initialize curl<br />');
}

curl_setopt($ch, CURLOPT_FILE, $fp);
curl_setopt($ch, CURLOPT_HEADER, 0);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);

$curlSucceeded = curl_exec($ch) !== false;
$curlError = curl_error($ch);

/*
* curl_close() is deprecated as of PHP 8.5, the handle is released as soon as
* the last reference to it goes away.
*/
unset($ch);
fclose($fp);

if(!$curlSucceeded){
	echo $curlError. '<br />';
} else {
	$zipFileSize = filesize($vcmsZipPath);
	$zipFileSizeInKB = ($zipFileSize === false ? 0 : $zipFileSize) / 1000;

	if($zipFileSizeInKB < 500){
		echo 'the zip file is too small: ' .$zipFileSizeInKB. ' KB<br />';
	} else {
		/*
		* unzip VCMS
		*/
		echo 'unzipping zip file<br />';

		$unzipOutput = array();
		$unzipStatus = 0;
		exec('unzip -q -d ' .escapeshellarg($tempDir). ' ' .escapeshellarg($vcmsZipPath), $unzipOutput, $unzipStatus);

		if($unzipStatus !== 0){
			echo 'unzip failed with exit code ' .$unzipStatus. '<br />';
		} elseif(!is_dir($vcmsUnzippedPath)){
			echo 'unexpected archive layout, directory not found: ' .$vcmsUnzippedPath. '<br />';
		} else {
			// build ----------------------------------------------

			/*
			* build engine in packages directory
			*/
			echo 'generating engine tar<br />';
			createEnginePackage($vcmsUnzippedPath, $tempDir, $packagesDir);

			/*
			* build module packages in packages directory
			*/
			$modules = listDirectory($vcmsUnzippedPath. '/modules');

			foreach($modules as $module){
				echo 'generating module tar: ' .$module. '<br />';
				createModulePackage($vcmsUnzippedPath. '/modules', $module, $packagesDir);
			}

			/*
			* build manifest
			*/
			echo 'generating manifest php<br />';
			createManifestJson($vcmsUnzippedPath);
		}
	}
}

// clean up ----------------------------------------------

echo 'deleting directory temp<br />';
deleteDirectory($tempDir);

echo 'htaccess<br />';
createVendorHtaccess();
