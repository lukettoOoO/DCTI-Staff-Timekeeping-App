<?php
$appId = OCA\DCTIStaffTimekeepingApp\AppInfo\Application::APP_ID; // application id, same as info.xml file id attribute, used to reference the app
\OCP\Util::addScript($appId, $appId . '-main'); // load JavaScript/Typescript files (the -main suffix corresponds to the file's name after the build step; see build.json for more information)
\OCP\Util::addStyle($appId, $appId . '-main'); // load CSS files (the -main suffix corresponds to the file's name after the build step; see build.json for more information)
?>
<div id="dctistafftimekeepingapp"></div> <!-- this is the mount point for the Vue.js app, which will be rendered in this div -->