<?php
namespace VIHA\AdvancedGraphsInteractive;

use ExternalModules\AbstractExternalModule;
use ExternalModules\ExternalModules;
use HtmlPage;

$project_id = filter_input(INPUT_GET, 'pid', FILTER_VALIDATE_INT);
$dash_id = filter_input(INPUT_GET, 'dash_id', FILTER_VALIDATE_INT);
if ($project_id === null || $project_id === false || $dash_id === null || $dash_id === false) {
    echo "<h1 style='color: red;'>Invalid dashboard or project ID</h1>";
    exit(0);
}

// Page header
$objHtmlPage = new HtmlPage();
$objHtmlPage->setPageTitle(remBr(br2nl($app_title))." | REDCap");
$objHtmlPage->PrintHeader(false);
$dashboard = $module->getDashboards($project_id, $dash_id)[0] ?? null;

// The link must carry the dashboard's random token, because project and dashboard IDs can be guessed.
// Every failure gives the same message, so it doesn't reveal which dashboards exist.
if ($dashboard === null || $dashboard['is_public'] != "1"
    || !$module->isValidPublicHash($project_id, $dash_id, $_GET['hash'] ?? null)
    || !$module->reportBelongsToProject($project_id, $dashboard['report_id'])) {
    echo "<h1>Advanced Graphs</h1><h2 style='color: red;'>This is not a publicly available dashboard</h2>";
    exit(0);
}

// Get the associated report ID from the dashboard
if (isset($dashboard['report_id'])) {
    $report_id = $dashboard['report_id'];
}

// If the report ID is null, then we need to alert the user that they need to create a report first.
if ($report_id == null) {
    echo "<h1>You need to create a report before you can create a dashboard.</h1>";
    // Header
    exit;
}

// Only the fields the charts use are sent to the browser, and never identifier fields. This is also
// checked when saving, but a field can be marked as an identifier after the dashboard was made public.
$chart_fields = $module->getDashboardFields($dashboard['body']);
if (count($module->getIdentifierFields($project_id, $chart_fields))) {
    echo "<h1>Advanced Graphs</h1><h2 style='color: red;'>" . $module::escape($module->tt('public_dashboard_identifier_fields')) . "</h2>";
    exit(0);
}

define('SUPER_USER', true);

// Get the report, data dictionary and report fields grouped by repeating instrument,
// each restricted to the chart fields
$report = $module->restrictReportToFields($module->getReport($project_id, $report_id), $chart_fields);
$data_dictionary = array_intersect_key($module->getDataDictionary($project_id), array_flip($chart_fields));
$report_fields_by_reapeat_instrument = $module->restrictReportFieldsToFields(
    $module->getReportFieldsByRepeatInstrument($project_id, $report_id), $chart_fields);

$js_module = $module->initializeJavascriptModuleObject();

$module->tt_transferToJavascriptModuleObject();

$module->loadJS('advanced-graphs/dist/AdvancedGraphs.umd.min.js');
$module->loadCSS('advanced-graphs/dist/AdvancedGraphs.css');

?>

<style>
    /* The public page has no REDCap project header above it, so give the dashboard title some room */
    #advanced_graphs {
        padding-top: 2rem;
    }
</style>

<div id="advanced_graphs">

</div>

<script>
    // in an anonymous function to avoid polluting the global namespace
    (function() {
        // Get the module object
        var module = <?=$module->getJavascriptModuleObjectName()?>;
        var dashboard = <?php echo json_encode($module::escape($dashboard)); ?>;
        var data_dictionary = <?php echo json_encode($module::escape($data_dictionary)); ?>;
        var report = <?php echo json_encode($module::escape($report)); ?>;
        var report_fields_by_reapeat_instrument = <?php echo json_encode($module::escape($report_fields_by_reapeat_instrument)); ?>;

        var app = AdvancedGraphs.createDashboardViewerApp(module, dashboard, report, data_dictionary, report_fields_by_reapeat_instrument);
        app.mount('#advanced_graphs');
    })();
</script>