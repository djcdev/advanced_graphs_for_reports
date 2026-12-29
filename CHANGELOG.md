# Changelog

## Unreleased (changes since v1.0.7)

### Before you upgrade
- **REDCap 14.6.4 or later is now required** (was 13.1.25).
- **Old public dashboard links stop working.** Copy the new links from the dashboard list.
- **Creating, editing, copying, deleting and arranging dashboards now needs REDCap's "Add/Edit Reports" right.** Viewing a dashboard needs access to its report.
- **Public dashboards need REDCap's public reports setting to be on** (Control Center > User Settings). If it is off, their links stop working.
- **Public dashboards can't use identifier fields.** Any that do will no longer display.
- **Some numbers will change** where they were wrong before; see "Corrected numbers".

### New
- Line chart: counts or summarizes records over a date or number field, with an optional line per category.
- Charts can be moved and resized on a dashboard with "Edit layout".
- Charts, tables and maps can be downloaded as images, and a whole dashboard can be printed or saved as a PDF.
- Dashboards can be copied from the dashboard list.
- Refreshed editor, with a palette editor and a confirmation before deleting a dashboard.

### Faster
- Pages load a smaller version of the module's script (1.1 MB instead of 3 MB).
- Viewing a dashboard or editing its layout loads only the fields its charts use, not the whole report.

### Security
- Public links carry a random token, which is cancelled when the dashboard is made private or deleted.
- Public dashboards follow REDCap's system setting for public reports: if it is off, public links stop working; if approval is needed, only an administrator can make a dashboard public.
- Public pages send only the fields their charts use, not the whole report.
- Dashboards can no longer be changed from another project, or show another project's report.

### Corrected numbers
- Minimum and maximum compare values as numbers, not text (9 used to beat 10).
- Table totals for mean, minimum and maximum are worked out from the records and labelled "Overall".
- Tables of means, minimums or maximums no longer show percents, and show a dash where there are no records.
- N/A counts include only records where the question was asked, which matters most in longitudinal projects.
- Replacing blank numbers on a map no longer changes the dashboard's other charts.
- Scatter and network charts always leave out records with a blank value. Their Drop/Replace choice is gone.

### Fixed
- Repeating instruments can be charted in longitudinal projects, and fields are listed once instead of once per event.
- Maps skip records without coordinates instead of placing them at 0, 0.
- Grouped bar charts draw each bar in its own group.
- True/false fields show their labels.
- "Wrap" and "Truncate" work on bar, stacked and grouped charts, and "Group Label Rotate" turns the group names.
- All chart forms share one layout, and missing labels and help text are filled in.
- The module no longer changes the look of REDCap's own menus and page header.
- Failed saves show an error instead of doing nothing.

### Internal
- Removed unused code left over from the older version.
