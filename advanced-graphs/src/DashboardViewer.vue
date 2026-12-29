<template>
  <div class="AG-viewer-title">
    <h1> {{ dashboard.title }}</h1>
    <div class="AG-viewer-buttons">
      <button v-if="hasCharts" type="button" class="btn btn-outline-secondary btn-sm" @click="print">
        <i class="fa fa-print" aria-hidden="true"></i> {{ module.tt('print_dashboard') }}
      </button>
      <a v-if="editLayoutUrl" :href="editLayoutUrl" class="btn btn-outline-primary btn-sm">
        <i class="fa fa-th-large" aria-hidden="true"></i> {{ module.tt('layout_edit_button') }}
      </a>
    </div>
  </div>
  <p v-if="message" class="AG-viewer-message text-danger" role="alert">{{ message }}</p>
  <div class="AG-viewer-dashboard">
    <dashboard-grid ref="grid" :rows="rows" :editable="false" :downloadable="true" @export-message="message = $event" />
  </div>
</template>

<script>
  import DashboardGrid from "./components/DashboardGrid.vue";
  import sanitizeMixin from "./sanitizeMixin.js";
  import { printDashboard } from "./chartExport.js";

  export default {
    name: "DashboardViewer",
    components: { DashboardGrid },
    mixins: [sanitizeMixin],
    // can_edit_layout is only true on view_dash.php; the public viewer leaves it false
    props: ['module', 'dashboard', 'report', 'data_dictionary', 'report_fields_by_repeat_instrument', 'can_edit_layout'],
    provide() {
      return {
        module: this.module,
        dashboard: this.dashboard,
        report: this.report,

        // Provide sanitized computed values
        data_dictionary: this.sanitized_data_dictionary,
        report_fields_by_repeat_instrument: this.sanitized_report_fields_by_repeat_instrument
      };
    },
    data() {
      return {
        message: '', // about a download or print that didn't work
      };
    },
    computed: {
      hasCharts() {
        return this.rows.some(row => row.some(cell => cell && cell.type));
      },
      editLayoutUrl() {
        if (!this.can_edit_layout || !this.dashboard || !this.dashboard.dash_id) return null;
        return this.module.getUrl('edit_dash_layout.php') + '&dash_id=' + encodeURIComponent(this.dashboard.dash_id);
      },

      rows() {
        return this.dashboard && this.dashboard.body ? JSON.parse(JSON.stringify(this.dashboard.body)) : [];
      },
    },
    methods: {
      async print() {
        this.message = '';
        try {
          await printDashboard(this.$refs.grid.$el, this.dashboard.title);
        } catch (error) {
          console.error(error);
          this.message = this.module.tt('print_error');
        }
      },
    },
  };
</script>

<style scoped>
.AG-viewer-dashboard {
  overflow: auto;
  margin: 0 2rem 1rem 2rem;
}

.AG-viewer-title {
  margin-left: 2rem;
  margin-right: 2rem;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
}

.AG-viewer-buttons {
  display: flex;
  flex: none;
  gap: 0.5rem;
}

.AG-viewer-message {
  margin: 0 2rem 0.5rem 2rem;
}
</style>
