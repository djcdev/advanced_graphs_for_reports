<?php
namespace VIHA\AdvancedGraphsInteractive;

use REDCap as REDCap;
use ExternalModules\AbstractExternalModule;
use ExternalModules\ExternalModules;

class AdvancedGraphsInteractive extends \ExternalModules\AbstractExternalModule
{
	public $dashboard_table_name = "advanced_graphs_dashboards_v2";

	public $module_js_path;
	public $module_css_path;

	function redcap_module_system_enable($version) {
		// Do stuff, e.g. create DB table
		$dashboard_table_name = $this->dashboard_table_name;
		try {
			$result = $this->query("CREATE TABLE if not exists $dashboard_table_name (
				dash_id INT AUTO_INCREMENT PRIMARY KEY,
				project_id INT, INDEX(project_id),
				report_id INT,
				live_filters json,
				title TEXT,
				body LONGTEXT,
				dash_order INT,
				is_public tinyint DEFAULT 0 NOT NULL,
				ts TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)"
			, []);
			$this->log("Created new $dashboard_table_name table (if one did not already exist)");
		} catch (\Throwable $e) {
			$this->log("Failed $this->PREFIX to create table $dashboard_table_name with error:\n".$e->getMessage());
		}
	}

	// Called when each link in config.json is rendered (and when its page is loaded directly).
	// Return null to hide the link, or return the (possibly modified) $link.
	// The "New dashboard" link is only shown on a report page, with that report's ID added.
    function redcap_module_link_check_display($project_id, $link)
    {
		$current_page_is_this_page = strpos($_SERVER["QUERY_STRING"],"page=edit_dash") > -1;
		$current_page_is_export_report = strpos($_SERVER["PHP_SELF"],"/DataExport/") > -1 && strpos($_SERVER["QUERY_STRING"],"&report_id=") > -1 && strpos($_SERVER["QUERY_STRING"],"&addedit") <= -1;

		$report_id = filter_input(INPUT_GET, 'report_id', FILTER_VALIDATE_INT);

		if ($link['id'] == "edit_dash") {
			// Returning null also makes REDCap refuse to load the page itself
			if (!$this->canEditDashboards($project_id)) return(null);

			if ($report_id !== null && $report_id !== false) {
				$link['url'] .= "&dash_id=0&report_id=$report_id";
			}
			if ($current_page_is_export_report)
				return($link);

			if ($current_page_is_this_page)
				$link['url'] = "#";
			else
				return(null);
		}

		return($link);
    }

	function redcap_module_ajax($action, $payload, $project_id, $record, $instrument, $event_id, $repeat_instance, $survey_hash, $response_id, $survey_queue_hash, $page, $page_full, $user_id, $group_id){
		// Everything except getReportName changes dashboards
		if ($action !== 'getReportName' && !$this->canEditDashboards($project_id)) {
			return json_encode($action === 'saveDashboard' ? ['error' => $this->tt('dashboard_no_edit_rights')] : false);
		}

        if($action === 'newDashboard'){
			$report_id = filter_var($payload, FILTER_VALIDATE_INT);
			if ($report_id === false || !$this->reportBelongsToProject($project_id, $report_id)) return json_encode(false);
            return json_encode($this->newDash($project_id, $report_id));
        }
		else if($action === 'saveDashboard'){
			// Use the project ID REDCap verified for this request, never one supplied by the client
			$newDash = $this->saveDash($project_id, $payload);
			if ($newDash) {
				return json_encode($newDash);
			}

			return "error man";
		}
		else if ($action === 'deleteDashboard') {
			$dash_id = filter_var($payload["dash_id"] ?? null, FILTER_VALIDATE_INT);
			if ($dash_id === false || $dash_id === null) return json_encode(false);
			return json_encode($this->deleteDash($project_id, $dash_id));
		}
		else if ($action === 'copyDashboard') {
			$dash_id = filter_var($payload["dash_id"] ?? null, FILTER_VALIDATE_INT);
			if ($dash_id === false || $dash_id === null) return json_encode(false);
			return json_encode($this->copyDash($project_id, $dash_id));
		}
		else if ($action === 'saveDashboardLayout') {
			$dash_id = filter_var($payload["dash_id"] ?? null, FILTER_VALIDATE_INT);
			if ($dash_id === false || $dash_id === null) return json_encode(false);
			return json_encode($this->saveDashLayout($project_id, $dash_id, $payload["layout"] ?? null));
		}
		else if ($action === 'getReportName') {
			// Use the project ID REDCap verified for this request, never one supplied by the client
			$report_id = filter_var($payload["report_id"] ?? null, FILTER_VALIDATE_INT);
			if ($report_id === false || $report_id === null || !$this->canViewReport($project_id, $report_id)) return json_encode(false);
			return $this->getReportName($project_id, $report_id);
		}
		else {
			return false;
		}
    }
	
	// Whether the current user may create, edit, copy, delete or publish dashboards in a project.
	// Uses REDCap's own "Add/Edit/Organize Reports" right, since dashboards are built from reports.
	public function canEditDashboards($project_id) {
		if (ExternalModules::isSuperUser()) return true;

		// REDCap keys privileges by lower-case username
		$username = strtolower((string)ExternalModules::getUsername());
		if ($username === '' || !$project_id) return false;
		$rights = \UserRights::getPrivileges($project_id, $username)[$project_id][$username] ?? null;
		return ($rights['reports'] ?? null) == 1;
	}

	// REDCap::getReport() finds the project from the report ID alone, so without this check a
	// dashboard could show the data of a report in another project.
	public function reportBelongsToProject($project_id, $report_id) {
		$q = $this->query("select 1 from redcap_reports where project_id = ? and report_id = ?", [$project_id, $report_id]);
		return (bool)$q->fetch_assoc();
	}

	// Whether the current user may view a report of this project (same rule as REDCap's report page)
	public function canViewReport($project_id, $report_id) {
		if (!$this->reportBelongsToProject($project_id, $report_id)) return false;
		if ($this->canEditDashboards($project_id)) return true;

		// getReportNames() reads the user's role and DAG from the global $user_rights
		global $user_rights;
		$username = strtolower((string)ExternalModules::getUsername());
		if ($username === '') return false;
		$rights = \UserRights::getPrivileges($project_id, $username)[$project_id][$username] ?? null;
		if (!$rights) return false;
		$original_rights = $user_rights;
		$user_rights = $rights;
		try {
			return \DataExport::getReportNames($report_id, true, false, true, $project_id) !== null;
		} finally {
			$user_rights = $original_rights;
		}
	}

	// Whether public dashboards may be shown at all. Follows REDCap's system setting for public reports
	// (Control Center > User Settings): '0' = off, '1' = on, '2' = an administrator must approve each one.
	public function publicDashboardsAllowed() {
		return in_array((string)($GLOBALS['reports_allow_public'] ?? '0'), ['1', '2'], true);
	}

	// What the current user can do with a dashboard's Public switch: 'open' (turn it on), 'approval' (only an
	// administrator can turn it on) or 'off' (nobody can)
	public function getPublicAccess() {
		if (!$this->publicDashboardsAllowed()) return 'off';
		if ((string)$GLOBALS['reports_allow_public'] === '1' || \UserRights::isSuperUserNotImpersonator()) return 'open';
		return 'approval';
	}

	private function publicHashKey($dash_id) {
		return 'public-hash-' . (int)$dash_id;
	}

	// Returns the random token in a public dashboard's link, creating it if there is none yet
	public function getPublicHash($project_id, $dash_id) {
		$hash = $this->getProjectSetting($this->publicHashKey($dash_id), $project_id);
		if (!is_string($hash) || $hash === '') {
			$hash = bin2hex(random_bytes(16));
			$this->setProjectSetting($this->publicHashKey($dash_id), $hash, $project_id);
		}
		return $hash;
	}

	public function isValidPublicHash($project_id, $dash_id, $hash) {
		$expected = $this->getProjectSetting($this->publicHashKey($dash_id), $project_id);
		return is_string($hash) && is_string($expected) && $expected !== '' && hash_equals($expected, $hash);
	}

	// Makes the current public link stop working for good; publishing again creates a new one
	public function revokePublicHash($project_id, $dash_id) {
		$this->removeProjectSetting($this->publicHashKey($dash_id), $project_id);
	}

	function loadJS($js_file, $folder = "js", $outputToPage=true) {
		if($this->module_js_path == null)
		{
			$this->module_js_path = str_replace("\\","/",$this->getModulePath())."js/";
		}
		// Create script tag
		$output = "<script type=\"text/javascript\" src=\"" . $this->getURL($js_file,  $this->module_js_path). "\"></script>\n";
		if ($outputToPage) {
			print $output;
		} else {
			return $output;
		}
	}

	// Output the link/style tag for a given CSS file
	function loadCSS($css_file, $folder = "css", $outputToPage=true)
	{
		if($this->module_css_path == null)
		{
			$this->module_css_path = str_replace("\\","/",$this->getModulePath())."css/";
		}
		// Create link tag
		$output = "<link rel=\"stylesheet\" type=\"text/css\" media=\"screen,print\" href=\"" . $this->getURL($css_file,  $this->module_css_path) . "\">\n";
		if ($outputToPage) {
			print $output;
		} else {
			return $output;
		}
	}
	

	// returns the data dictionary for a project
	public function getDataDictionary($project_id) {
		return REDCap::getDataDictionary($project_id, 'array');
	}

	// returns the name of the report
	public function getReportName($project_id, $report_id) {
		$sql = "select title from redcap_reports where project_id = ? and report_id = ?";
		$q = $this->query($sql, [$project_id, $report_id]);
		$row = $q->fetch_assoc();
		return $row['title'] ?? '';
	}

	// returns the report fields
	public function getReportFields($project_id, $report_id) {
		$fields = array();
		$sql = "select * from redcap_reports_fields where report_id = ?
				order by field_order";
		$q = $this->query($sql, [$report_id]);
		while ($row =  $q->fetch_assoc()) {
			$fields[] = $row['field_name'];
		}
		return $fields;
	}
	
	// Returns the report's fields grouped by repeating instrument: [form_name => {form_name, label, fields}].
	// The '' group holds the fields that aren't in a repeating instrument, including those in repeating events,
	// whose report rows have no instrument name either.
	// An instrument can repeat in some events but not in others. Its fields are then in both groups.
	public function getReportFieldsByRepeatInstrument($project_id, $report_id) {
		$Proj = new \Project($project_id);
		$data_dictionary = $this->getDataDictionary($project_id);

		// Find the instruments that repeat in some event, and those that don't repeat in some event
		$repeating = [];
		$non_repeating = [];
		foreach ($Proj->eventsForms as $event_id => $forms) {
			foreach ($forms as $form) {
				if ($Proj->isRepeatingForm($event_id, $form)) $repeating[$form] = true;
				else $non_repeating[$form] = true;
			}
		}

		$groups = [];
		// $Proj->forms keeps the instruments in project order
		foreach (array_keys($Proj->forms) as $form) {
			if (isset($repeating[$form])) {
				$groups[$form] = ["form_name" => $form, "label" => REDCap::getInstrumentNames($form, $project_id), "fields" => []];
			}
		}
		$groups[""] = ["form_name" => "", "label" => $this->tt('non_repeat_instrument_label'), "fields" => []];

		foreach ($this->getReportFields($project_id, $report_id) as $field_name) {
			$field = $data_dictionary[$field_name] ?? null;
			if (!$field) continue;

			$form = $field['form_name'];
			if (isset($repeating[$form])) $groups[$form]['fields'][] = $field;
			if (isset($non_repeating[$form])) $groups[""]['fields'][] = $field;
		}

		if (!count($groups[""]['fields'])) unset($groups[""]);

		return $groups;
	}

	// Returns the names of the fields that are never asked in a report row, given its event and its repeating
	// instrument ('' for a row that isn't part of one)
	private function getUncollectedFields($Proj, $event_id, $repeat_instrument) {
		$uncollected = [];
		foreach ($Proj->metadata as $field_name => $attributes) {
			$form = $attributes['form_name'];
			if ($field_name === $Proj->table_pk) continue;
			$collected = $repeat_instrument !== ''
				? $form === $repeat_instrument
				: in_array($form, $Proj->eventsForms[$event_id] ?? [], true) && !$Proj->isRepeatingForm($event_id, $form);
			if (!$collected) $uncollected[] = $field_name;
		}
		return $uncollected;
	}

	// Returns the report as a flat list of rows. A field that is never asked in a row's event or instrument is
	// left out of that row if it is blank, so that charts can tell it from a question that wasn't answered.
	function getReport($project_id, $report_id) {
		return $this->flattenReport(new \Project($project_id), REDCap::getReport($report_id, 'array'));
	}

	// Takes the array format of REDCap::getReport(): [record => [event_id => fields, 'repeat_instances' => ...]]
	private function flattenReport($Proj, $report) {
		$uncollected_fields = [];
		$removeUncollected = function ($row, $event_id, $repeat_instrument) use ($Proj, &$uncollected_fields) {
			$fields = $uncollected_fields[$event_id][$repeat_instrument] ??= $this->getUncollectedFields($Proj, $event_id, $repeat_instrument);
			foreach ($fields as $field) {
				if (!array_key_exists($field, $row)) continue;
				// Checkbox values are arrays of choice => '0' or '1'
				$is_blank = is_array($row[$field]) ? !in_array('1', $row[$field]) : (string)$row[$field] === '';
				if ($is_blank) unset($row[$field]);
			}
			return $row;
		};

		// Flatten the report
		$flattened_report = array();

		// For each record in the report
		foreach ($report as $record) {
			// For each event in the record whose key isn't 'repeat_instances'
			foreach ($record as $event_id => $event) {
				if ($event_id != 'repeat_instances') {
					// Add the event id, an empty repeat instrument, and an empty repeat instance to the event
					$event['redcap_repeat_instrument'] = '';
					$event['redcap_repeat_instance'] = '';
					$event['redcap_event_name'] = $event_id;

					// Add the event to the flattened report
					$flattened_report[] = $removeUncollected($event, $event_id, '');

					// Continue to the next event
					continue;
				}

				// For the event whose key is 'repeat_instances'
				foreach ($event as $event_id => $repeat_instruments) {
					// For each repeat instrument in the event
					foreach ($repeat_instruments as $repeat_instrument => $repeat_instances) {
						// For each repeat instance in the repeat instrument
						foreach ($repeat_instances as $repeat_instance => $repeat_instance_data) {
							// Add the event id, repeat instrument, and repeat instance to the added repeat instance to the flattened report
							$repeat_instance_data['redcap_repeat_instrument'] = $repeat_instrument;
							$repeat_instance_data['redcap_repeat_instance'] = $repeat_instance;
							$repeat_instance_data['redcap_event_name'] = $event_id;

							// Add the repeat instance to the flattened report
							$flattened_report[] = $removeUncollected($repeat_instance_data, $event_id, (string)$repeat_instrument);
						}
					}
				}
			}
		}

		// Return the flattened report
		return $flattened_report;
	}

	// Chart parameters whose value is a single report field name
	const CHART_FIELD_KEYS = ['categorical_field', 'categorical_field_one', 'categorical_field_two',
		'numeric_field', 'numeric_field_y', 'x_field', 'location_identifier'];

	// Columns added by getReport() that charts use to filter rows by instrument/event
	const REPORT_ROW_KEYS = ['redcap_repeat_instrument', 'redcap_repeat_instance', 'redcap_event_name'];

	// Returns the unique field names used by the charts in a dashboard body
	// (an array of rows, each an array of cells {type, parameters, layout}).
	public function getDashboardFields($body) {
		$fields = [];
		if (!is_array($body)) return $fields;

		foreach ($body as $row) {
			if (!is_array($row)) continue;
			foreach ($row as $cell) {
				$parameters = is_array($cell) ? ($cell['parameters'] ?? null) : null;
				if (!is_array($parameters)) continue;

				foreach (self::CHART_FIELD_KEYS as $key) {
					if (is_string($parameters[$key] ?? null) && $parameters[$key] !== '') {
						$fields[] = $parameters[$key];
					}
				}

				// Likert charts: a list of field names
				if (is_array($parameters['category_fields'] ?? null)) {
					foreach ($parameters['category_fields'] as $field) {
						if (is_string($field) && $field !== '') $fields[] = $field;
					}
				}

				// Maps: a JSON string {"latitude": {"field_name": ...}, "longitude": {...}}, which may
				// have been stored HTML-escaped
				if (is_string($parameters['coordinate_selector'] ?? null)) {
					$coordinates = json_decode(html_entity_decode($parameters['coordinate_selector'], ENT_QUOTES), true);
					foreach (['latitude', 'longitude'] as $axis) {
						$field = is_array($coordinates) ? ($coordinates[$axis]['field_name'] ?? null) : null;
						if (is_string($field) && $field !== '') $fields[] = $field;
					}
				}
			}
		}

		return array_values(array_unique($fields));
	}

	// Returns what a page needs to draw a dashboard's charts, limited to $chart_fields (see getDashboardFields):
	// [report rows, data dictionary, report fields by repeating instrument].
	// The chart editor needs every field, so it doesn't use this.
	public function getChartData($project_id, $report_id, $chart_fields) {
		return [
			$this->restrictReportToFields($this->getReport($project_id, $report_id), $chart_fields),
			array_intersect_key($this->getDataDictionary($project_id), array_flip($chart_fields)),
			$this->restrictReportFieldsToFields($this->getReportFieldsByRepeatInstrument($project_id, $report_id), $chart_fields),
		];
	}

	// Returns those of $fields that the data dictionary marks as identifiers
	public function getIdentifierFields($project_id, $fields) {
		$data_dictionary = $this->getDataDictionary($project_id);
		return array_values(array_filter($fields, function ($field) use ($data_dictionary) {
			return ($data_dictionary[$field]['identifier'] ?? '') === 'y';
		}));
	}

	// Keeps only $fields (plus the instrument/event columns) in each report row
	public function restrictReportToFields($report, $fields) {
		$keep = array_flip(array_merge($fields, self::REPORT_ROW_KEYS));
		return array_map(function ($row) use ($keep) {
			return array_intersect_key($row, $keep);
		}, $report);
	}

	// Keeps only $fields in the output of getReportFieldsByRepeatInstrument, dropping empty instruments
	public function restrictReportFieldsToFields($report_fields_by_repeat_instrument, $fields) {
		$restricted = [];
		foreach ($report_fields_by_repeat_instrument as $instrument => $info) {
			$info['fields'] = array_values(array_filter($info['fields'], function ($field) use ($fields) {
				return in_array($field['field_name'], $fields, true);
			}));
			if (count($info['fields'])) $restricted[$instrument] = $info;
		}
		return $restricted;
	}


	// A function that creates a new dashboard and returns the corresponding dashboard object
	public function newDash($pid, $report_id) {
		$dashboard_table_name = $this->dashboard_table_name;
		// Get next dash_order number
		$q = $this->query("select max(dash_order) from $dashboard_table_name where project_id = ?", [$pid]);
		$new_dash_order = $q->fetch_assoc();
		$new_dash_order = $new_dash_order['max(dash_order)'];
		$new_dash_order = ($new_dash_order == '') ? 1 : $new_dash_order+1;

		// Create new dashboard
		$errno = 0;
		$this->query("START TRANSACTION", []);
		// Insert
		$sql = "insert into $dashboard_table_name 
				(project_id, report_id, title, body, dash_order, is_public)
				values (?, ?, ?, ?, ?, ?)";
		$params = [$pid, $report_id, $this->tt("new_dashboard"), "[]", $new_dash_order, 0];

		$query = $this->query($sql, $params);
		if (!$query) $errno += 1;

		// Get the new dashboard id
		$result = $this->query("SELECT LAST_INSERT_ID() as last_id", []);
		
		if (!$result) $errno += 1;
		
		$row = $result->fetch_assoc();
		$last_id = $row['last_id'];

		// Commit
		$this->query("COMMIT", []);

		if ($errno > 0) {
			$this->query("ROLLBACK", []);
			return [];
		}

		// Return the new dashboard
		return $this->getDashboards($pid, $last_id)[0];
	}

	// A function that takes a dashboard and saves it to the database
	// $pid must be the trusted project ID from the request context, not a value from $dashboard.
	public function saveDash($pid, $dashboard) {
		$dashboard_table_name = $this->dashboard_table_name;
		// Count errors
		$errors = 0;

		// Get dashboard id
		$dash_id = filter_var($dashboard['dash_id'] ?? null, FILTER_VALIDATE_INT);
		if ($dash_id === false || $dash_id === null) return false;

		// Make sure the dashboard belongs to this project
		$dash = $this->getDashboards($pid, $dash_id);
		if (empty($dash)) return false;

		// Report title
		$title = decode_filter_tags($dashboard['title']);
		$body = json_encode($dashboard['body']);

		// Store exactly 1 or 0 whatever form the flag arrives in (true, "1", false, "0", ...)
		$is_public = filter_var($dashboard['is_public'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;

		// A public dashboard must not chart identifier fields: their values would be sent to anyone with the link
		if ($is_public) {
			$chart_fields = $this->getDashboardFields($dashboard['body'] ?? null);

			// Without permission to make dashboards public, one that already is can stay public, but it can't
			// show more fields than it did
			$access = $this->getPublicAccess();
			if ($access !== 'open') {
				$public_fields = $dash[0]['is_public'] == "1" ? $this->getDashboardFields($dash[0]['body']) : null;
				if ($public_fields === null || count(array_diff($chart_fields, $public_fields))) {
					return ['error' => $this->tt($access === 'off' ? 'public_off_error' : 'public_approval_error')];
				}
			}

			$identifiers = $this->getIdentifierFields($pid, $chart_fields);
			if (count($identifiers)) {
				return ['error' => $this->tt('public_identifier_fields_error', implode(', ', $identifiers))];
			}
		}

		// Update dashboard
		$sql = "update $dashboard_table_name set 
				title = ?, 
				body = ?, 
				is_public = ?
				where project_id = ? and dash_id = ?";
		$params = [$title, $body, $is_public, $pid, $dash_id];

		$query = $this->query($sql, $params);
		if (!$query) $errors += 1;

		if (!$is_public) $this->revokePublicHash($pid, $dash_id);

		// Return the new dashboard
		return $this->getDashboards($pid, $dash_id);
	}

	// Saves chart positions from the layout page. $layout is a list of
	// {row, col, x, y, w, h}; each position is stored on its cell as cell['layout'].
	// Only the positions are taken from the client; the charts themselves come from the database.
	public function saveDashLayout($pid, $dash_id, $layout)
	{
		$dashboard_table_name = $this->dashboard_table_name;
		if (!is_array($layout)) return false;

		$q = $this->query("select body from $dashboard_table_name where project_id = ? and dash_id = ?", [$pid, $dash_id]);
		$dash = $q->fetch_assoc();
		if (!$dash) return false;

		// Decode as objects (not arrays) so empty {} values survive the round trip unchanged
		$body = json_decode($dash['body']);
		if (!is_array($body)) return false;

		$grid_columns = 12;
		foreach ($layout as $item) {
			if (!is_array($item)) return false;
			$values = [];
			foreach (['row', 'col', 'x', 'y', 'w', 'h'] as $key) {
				$value = filter_var($item[$key] ?? null, FILTER_VALIDATE_INT);
				if ($value === false || $value === null) return false;
				$values[$key] = $value;
			}
			$row = $values['row'];
			$col = $values['col'];
			if (!isset($body[$row]) || !is_array($body[$row]) || !isset($body[$row][$col]) || !is_object($body[$row][$col])) return false;

			$w = max(1, min($grid_columns, $values['w']));
			$body[$row][$col]->layout = (object)[
				'x' => max(0, min($grid_columns - $w, $values['x'])),
				'y' => max(0, min(10000, $values['y'])),
				'w' => $w,
				'h' => max(1, min(1000, $values['h'])),
			];
		}

		$query = $this->query("update $dashboard_table_name set body = ? where project_id = ? and dash_id = ?",
			[json_encode($body), $pid, $dash_id]);
		return $query ? true : false;
	}

	// Return all dashboards (unless one is specified explicitly) as an array of their attributes
	public function getDashboards($project_id, $dash_id=null)
	{

		$dashboard_table_name = $this->dashboard_table_name;
		// Get all dashboards
		$sql = "select * from $dashboard_table_name where project_id = ?";
		$params = [$project_id];
		// Strict, so that a dash_id of 0 finds nothing rather than every dashboard
		if ($dash_id !== null) {
			$sql .= " and dash_id = ?";
			$params[] = $dash_id;
		}
		$sql .= " order by dash_order";
		$q = $this->query($sql, $params);
		$dashboards = [];
		while ($row = $q->fetch_assoc()) {
			// We need to decode the json in the body as we end up echo'ing out the 
			// dashboard, which requires that we escape the dashboard, which messes
			// up the json. 
			$row['body'] = json_decode($row['body'],true);
			$dashboards[] = $row;
		}
		
		return $dashboards;
	}
	
	// Delete a report
	public function deleteDash($pid, $dash_id)
	{
		$dashboard_table_name = $this->dashboard_table_name;
		// Delete report
		$sql = "delete from $dashboard_table_name where project_id = ? and dash_id = ?";
		$params = array($pid, $dash_id);
		$q = $this->query($sql, $params);
		if (!$q) return false;
		$this->revokePublicHash($pid, $dash_id);
		// Fix ordering of reports (if needed) now that this report has been removed
		$this->checkDashOrder($pid);

		// Return success
		return true;
	}

	// Copy a dashboard, placing the copy directly after the original.
	// Returns the new dashboard object, or false on failure.
	public function copyDash($pid, $dash_id)
	{
		$dashboard_table_name = $this->dashboard_table_name;

		// Read the raw row (getDashboards() decodes body, which we don't want here)
		$q = $this->query("select * from $dashboard_table_name where project_id = ? and dash_id = ?", [$pid, $dash_id]);
		$dash = $q->fetch_assoc();
		if (!$dash) return false;

		$new_dash_order = ((int)$dash['dash_order']) + 1;
		$new_title = $dash['title'] . " " . $this->tt("dashboard_copy_suffix");

		$errors = 0;
		$new_dash_id = null;
		$this->query("START TRANSACTION", []);
		try {
			// Shift later dashboards down to make room for the copy
			$sql = "update $dashboard_table_name set dash_order = dash_order + 1
					where project_id = ? and dash_order >= ?";
			if (!$this->query($sql, [$pid, $new_dash_order])) $errors++;

			// Insert the copy (always private)
			$sql = "insert into $dashboard_table_name
					(project_id, report_id, live_filters, title, body, dash_order, is_public)
					values (?, ?, ?, ?, ?, ?, 0)";
			$params = [$pid, $dash['report_id'], $dash['live_filters'], $new_title, $dash['body'], $new_dash_order];
			if (!$this->query($sql, $params)) $errors++;

			$result = $this->query("SELECT LAST_INSERT_ID() as last_id", []);
			if (!$result) $errors++;
			else $new_dash_id = $result->fetch_assoc()['last_id'];
		} catch (\Throwable $e) {
			$this->log("Failed to copy dashboard $dash_id: " . $e->getMessage());
			$errors++;
		}

		if ($errors > 0) {
			$this->query("ROLLBACK", []);
			return false;
		}
		$this->query("COMMIT", []);

		// Just in case, make sure that all dashboard orders are correct
		$this->checkDashOrder($pid);

		return $this->getDashboards($pid, $new_dash_id)[0];
	}

	// Checks for errors in the dashboard order of all dashboards (in case their numbering gets off)
	public function checkDashOrder($pid)
	{
		$dashboard_table_name = $this->dashboard_table_name;	
		// Do a quick compare of the field_order by using Arithmetic Series (not 100% reliable, but highly reliable and quick)
		// and make sure it begins with 1 and ends with field order equal to the total field count.
		$sql = "select sum(dash_order) as actual, round(count(1)*(count(1)+1)/2) as ideal,
				min(dash_order) as min, max(dash_order) as max, count(1) as dash_count
				from $dashboard_table_name where project_id = ?";
		$q = $this->query($sql, [$pid]);
		$row = $q->fetch_assoc();
		db_free_result($q);
		if ( ($row['actual'] != $row['ideal']) || ($row['min'] != '1') || ($row['max'] != $row['dash_count']) )
		{
			return $this->fixDashOrder($pid);
		}
	}

	// Fixes the dashboard order of all dashboards (if somehow their numbering gets off)
	public function fixDashOrder($pid)
	{
		$dashboard_table_name = $this->dashboard_table_name;
		// Set all dash_orders to null
		$sql = "select @n := 0";
		$this->query($sql, []);
		// Reset field_order of all fields, beginning with "1"
		$sql = "update $dashboard_table_name
				set dash_order = @n := @n + 1 where project_id = ?
				order by dash_order, dash_id";
		if (!$this->query($sql, [$pid]))
		{
			// If unique key prevented easy fix, then do manually via looping
			$sql = "select dash_id from $dashboard_table_name
					where project_id = ?
					order by dash_order, dash_id";
			$q = $this->query($sql, [$pid]);
			$dash_order = 1;
			$dash_orders = array();
			while ($row = $q->fetch_assoc()) {
				$dash_orders[$row['dash_id']] = $dash_order++;
			}
			// Reset all orders to null
			$sql = "update $dashboard_table_name set dash_order = null where project_id = ?";
			$this->query($sql, [$pid]);
			foreach ($dash_orders as $dash_id=>$dash_order) {
				// Set order of each individually
				$sql = "update $dashboard_table_name
						set dash_order = ?
						where project_id = ? and dash_id = ?";
				$this->query($sql, [$dash_order, $pid, $dash_id]);
			}
		}
		// Return boolean on success
		return true;
	}

	public static function escape($value){
		$type = gettype($value);

		/**
		 * The unnecessary casting on these first few types exists solely to inform psalm and avoid warnings.
		 */
		if($type === 'boolean'){
			return (bool) $value;
		}
		else if($type === 'integer'){
			return (int) $value;
		}
		else if($type === 'double'){
			return (float) $value;
		}
		else if($type === 'array'){
			$newValue = [];
			foreach($value as $key=>$subValue){
				$key = static::escape($key);
				$subValue = static::escape($subValue);
				$newValue[$key] = $subValue;
			}

			return $newValue;
		}
		else if($type === 'NULL'){
			return null;
		}
		else{
			/**
			* Handle strings, resources, and custom objects (via the __toString() method. 
			* Apart from escaping, this produces that same behavior as if the $value was echoed or appended via the "." operator.
			*/
			return htmlspecialchars(''.$value, ENT_QUOTES);
		}
	}
}
