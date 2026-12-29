<?php
namespace VIHA\AdvancedGraphsInteractive;

	use ExternalModules\AbstractExternalModule;
	use ExternalModules\ExternalModules;

	include APP_PATH_DOCROOT . 'ProjectGeneral/header.php';

	// Get the project ID
	$project_id = filter_input(INPUT_GET, 'pid', FILTER_VALIDATE_INT);
	if ($project_id === null || $project_id === false) {
		echo "<h1 style='color: red;'>Unable to obtain project ID</h1>";
		include APP_PATH_DOCROOT . 'ProjectGeneral/footer.php';
		exit;
	}

	// Users who can't edit dashboards only see those whose report they can view
	$can_edit = $module->canEditDashboards($project_id);
	$dashboards = [];
	foreach ($module->getDashboards($project_id) as $dashboard) {
		if (!$can_edit && !$module->canViewReport($project_id, $dashboard['report_id'])) continue;
		// Without a token the list shows that the link is turned off
		if ($dashboard['is_public'] == "1" && $module->publicDashboardsAllowed()) {
			$dashboard['public_hash'] = $module->getPublicHash($project_id, $dashboard['dash_id']);
		}
		$dashboards[] = $dashboard;
	}


	$module->loadJS('advanced-graphs/dist/AdvancedGraphs.umd.min.js');
	$module->loadCSS('advanced-graphs/dist/AdvancedGraphs.css');

	$js_module = $module->initializeJavascriptModuleObject();
	$module->tt_transferToJavascriptModuleObject();
?>

<div id="advanced_graphs">

</div>

<script>
	    // in an anonymous function to avoid polluting the global namespace
		$(document).ready(function() {
			var module = <?=ExternalModules::getJavascriptModuleObjectName($module)?>;
			var dashboards = <?php echo json_encode($module::escape($dashboards)); ?>;

			// Initialize the module from AdvancedGraphsModule.js
			var app = AdvancedGraphs.createDashboardListApp(module, dashboards, <?php echo $can_edit ? 'true' : 'false'; ?>);

			app.mount('#advanced_graphs');
		});
</script>

<?php
// Footer
include APP_PATH_DOCROOT . 'ProjectGeneral/footer.php';
?>