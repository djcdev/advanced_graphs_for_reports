<?php
namespace VIHA\AdvancedGraphsInteractive;

use ExternalModules\AbstractExternalModule;
use ExternalModules\ExternalModules;

include APP_PATH_DOCROOT . 'ProjectGeneral/header.php';

// Get the project ID
$project_id = filter_input(INPUT_GET, 'pid', FILTER_VALIDATE_INT);
$dash_id = filter_input(INPUT_GET, 'dash_id', FILTER_VALIDATE_INT);
if ($project_id === null || $project_id === false) {
    echo "<h1 style='color: red;'>Unable to obtain project ID</h1>";
    include APP_PATH_DOCROOT . 'ProjectGeneral/footer.php';
    exit;
}
if (!$module->canEditDashboards($project_id)) {
    echo "<h1 style='color: red;'>" . $module::escape($module->tt('dashboard_no_edit_rights')) . "</h1>";
    include APP_PATH_DOCROOT . 'ProjectGeneral/footer.php';
    exit;
}
if ($dash_id === null || $dash_id === false) {
    $dash_id = 0;
}

// Get the dashboard from
if ($dash_id == 0) {
    $dashboard = array();
} else {
    $dashboard = $module->getDashboards($project_id, $dash_id)[0] ?? null;
}
if ($dashboard === null) {
    echo "<h1 style='color: red;'>" . $module::escape($module->tt('dashboard_not_found')) . "</h1>";
    include APP_PATH_DOCROOT . 'ProjectGeneral/footer.php';
    exit;
}

// Get the associated report ID from the dashboard
if (isset($dashboard['report_id'])) {
    $report_id = $dashboard['report_id'];
} else {
    // Get the reffering URL
    $referring_url = $_SERVER['HTTP_REFERER'];
    
    // parse the URL
    $url_parts = parse_url($referring_url);

    // Get the query string
    $query_string = $url_parts['query'];

    // Parse the query string
    parse_str($query_string, $query_parts);

    // Get the report ID if there is one
    if (isset($query_parts['report_id'])) {
        $report_id = filter_var($query_parts['report_id'], FILTER_VALIDATE_INT);
    } else {
        $report_id = null;
    }

}

// If the report ID is null, then we need to alert the user that they need to create a report first.
if ($report_id == null) {
    echo "<h1>You need to create a report before you can create a dashboard.</h1>";
    // Header
    include APP_PATH_DOCROOT . 'ProjectGeneral/footer.php';
    exit;
}

// The report must belong to this project and be one the user can view
if (!$module->canViewReport($project_id, $report_id)) {
    echo "<h1 style='color: red;'>" . $module::escape($module->tt('dashboard_no_report_access')) . "</h1>";
    include APP_PATH_DOCROOT . 'ProjectGeneral/footer.php';
    exit;
}

// Get the report
$report = $module->getReport($project_id, $report_id);

// Get the data dictionary
$data_dictionary = $module->getDataDictionary($project_id);

// Get the report fields by the repeating instruments
$report_fields_by_reapeat_instrument = $module->getReportFieldsByRepeatInstrument($project_id, $report_id);

// Initialize the module
$js_module = $module->initializeJavascriptModuleObject();

// Transfer the language keys to the module
$module->tt_transferToJavascriptModuleObject();

$module->loadJS('advanced-graphs/dist/AdvancedGraphs.umd.min.js');
$module->loadCSS('advanced-graphs/dist/AdvancedGraphs.css');

?>

<div id="advanced_graphs">
    
</div>

<script>
    // in an anonymous function to avoid polluting the global namespace
    $(document).ready(function() {
        // Get the module object
        var module = <?=$module->getJavascriptModuleObjectName()?>;
        var dashboard = <?php echo json_encode($module::escape($dashboard)); ?>;
        var data_dictionary = <?php echo json_encode($module::escape($data_dictionary)); ?>;
        var report = <?php echo json_encode($module::escape($report)); ?>;
        var report_fields_by_reapeat_instrument = <?php echo json_encode($module::escape($report_fields_by_reapeat_instrument)); ?>;

        var app = AdvancedGraphs.createDashboardEditorApp(module, dashboard, report, data_dictionary, report_fields_by_reapeat_instrument, <?php echo json_encode($module->getPublicAccess()); ?>);
        app.mount('#advanced_graphs');
    });
</script>

<?php
// Footer
include APP_PATH_DOCROOT . 'ProjectGeneral/footer.php';
?>