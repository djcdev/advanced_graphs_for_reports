<!-- LineGraphForm.vue -->
<template>
    <form @submit.prevent>
        <instrument-selector
            v-model="formData.instrument"
            :availableInstruments="availableInstruments"
        ></instrument-selector>
        <!-- Keyed so that the field lists start again when the instrument changes -->
        <div v-if="typeof formData.instrument === 'string'" :key="formData.instrument">
            <div>
                <helpful-parameter :label-text="module.tt('title')" :help-text="module.tt('title_help')">
                    <input type="text" v-model="formData.title">
                </helpful-parameter>
                <helpful-parameter :label-text="module.tt('description')" :help-text="module.tt('description_help')">
                    <input type="text" v-model="formData.description">
                </helpful-parameter>
            </div>
            <div class="AG-two-panes">
            <div class="AG-pane">
                <helpful-parameter :label-text="module.tt('line_x_field')" :help-text="module.tt('line_x_field_help')">
                    <scatter-field-selector v-model="formData.x_field" :fields="fields"></scatter-field-selector>
                </helpful-parameter>
                <helpful-parameter
                    v-if="xIsDate"
                    :label-text="module.tt('line_time_interval')"
                    :help-text="module.tt('line_time_interval_help')">
                    <radio-component
                        v-model="formData.time_interval"
                        name="time_interval"
                        :values="['day', 'week', 'month']"
                        defaultValue="month"
                        :labels="[module.tt('line_day'), module.tt('line_week'), module.tt('line_month')]"
                    ></radio-component>
                </helpful-parameter>
            </div>
            <div class="AG-pane">
                <helpful-parameter :label-text="module.tt('line_numeric_field')" :help-text="module.tt('line_numeric_field_help')">
                    <numeric-field-selector v-model="formData.numeric_field" :fields="fields"></numeric-field-selector>
                </helpful-parameter>
                <helpful-parameter
                    v-if="formData.numeric_field"
                    :label-text="module.tt('bar_aggregation_function')"
                    :help-text="module.tt('line_aggregation_function_help')">
                    <radio-component
                        v-model="formData.aggregation_function"
                        name="aggregation_function"
                        :values="['mean', 'sum', 'min', 'max', 'count']"
                        defaultValue="mean"
                        :labels="[module.tt('mean'), module.tt('sum'), module.tt('min'), module.tt('max'), module.tt('count')]"
                    ></radio-component>
                </helpful-parameter>
                <helpful-parameter :label-text="module.tt('line_group_field')" :help-text="module.tt('line_group_field_help')">
                    <categorical-field-selector v-model="formData.categorical_field" :fields="fields"></categorical-field-selector>
                </helpful-parameter>
                <helpful-parameter
                    v-if="formData.categorical_field"
                    :label-text="module.tt('bar_na_category')"
                    :help-text="module.tt('bar_na_category_help')">
                    <radio-component
                        v-model="formData.na_category"
                        name="na_category"
                        :values="['keep', 'drop']"
                        defaultValue="keep"
                        :labels="[module.tt('bar_keep'), module.tt('bar_drop')]"
                    ></radio-component>
                </helpful-parameter>
                <helpful-parameter :label-text="module.tt('palette')" :help-text="module.tt('line_palette_help')">
                    <palette-selector v-model="formData.palette_brewer"></palette-selector>
                </helpful-parameter>
            </div>
            </div>
        </div>
    </form>
</template>

<script>
import { toRaw } from 'vue';
import HelpfulParameter from '@/components/HelpfulParameter.vue';
import InstrumentSelector from '@/components/InstrumentSelector.vue';
import RadioComponent from '@/components/RadioComponent.vue';
import CategoricalFieldSelector from '@/components/CategoricalFieldSelector.vue';
import NumericFieldSelector from '@/components/NumericFieldSelector.vue';
import ScatterFieldSelector from '@/components/ScatterPlot/ScatterFieldSelector.vue';
import PaletteSelector from '@/components/PaletteSelector.vue';
import { isDateField, isNumericField } from '@/utils';
import { LINE_PALETTE } from './lineChartOptions.js';

const withPalette = (data) => {
    const formData = data || {};
    if (!formData.palette_brewer) formData.palette_brewer = [...LINE_PALETTE];
    return formData;
};

export default {
    name: 'LineGraphForm',
    components: {
        HelpfulParameter,
        InstrumentSelector,
        RadioComponent,
        CategoricalFieldSelector,
        NumericFieldSelector,
        ScatterFieldSelector,
        PaletteSelector,
    },
    inject: ['module', 'report_fields_by_repeat_instrument'],
    props: {
        cellData: {
            type: Object,
            default: null,
        },
    },
    emits: ['isReady', 'updateCellData'],
    data() {
        return {
            formData: withPalette(this.cellData),
        };
    },
    mounted() {
        this.$emit('isReady', this.isFormReady);
    },
    computed: {
        fields() {
            return this.report_fields_by_repeat_instrument[this.formData.instrument].fields;
        },
        xIsDate() {
            const field = this.fields.find(f => f.field_name === this.formData.x_field);
            return !!field && isDateField(field);
        },
        isFormReady() {
            // numeric_field is '' when counting rows, so only null/undefined means "not chosen"
            return typeof this.formData.instrument === 'string'
                && !!this.formData.x_field
                && typeof this.formData.numeric_field === 'string';
        },
        availableInstruments() {
            return Object.fromEntries(Object.entries(this.report_fields_by_repeat_instrument)
                .filter(([name]) => this.instrumentCanCreate(this.report_fields_by_repeat_instrument, name)));
        },
    },
    watch: {
        isFormReady(ready) {
            this.$emit('isReady', ready);
        },
        // Fields of one instrument don't exist in another
        'formData.instrument'(instrument, previous) {
            if (typeof previous !== 'string') return;
            this.formData.x_field = null;
            this.formData.numeric_field = null;
            this.formData.categorical_field = null;
        },
        // The options under the preview replace the cell's data. Pick that up here, or the next change
        // in this form would overwrite those options.
        cellData(data) {
            if (data && toRaw(data) !== toRaw(this.formData)) this.formData = data;
        },
        formData: {
            handler(data) {
                this.$emit('updateCellData', data);
            },
            deep: true,
        },
    },
    methods: {
        // Called by EditorCell without an instance, to decide whether to offer this graph type
        isCreatable(report_fields_by_repeat_instrument) {
            return Object.keys(report_fields_by_repeat_instrument)
                .some(name => this.instrumentCanCreate(report_fields_by_repeat_instrument, name));
        },
        instrumentCanCreate(report_fields_by_repeat_instrument, instrument_name) {
            return report_fields_by_repeat_instrument[instrument_name].fields
                .some(field => isNumericField(field) || isDateField(field));
        },
    },
};
</script>

<style scoped>
    .AG-two-panes {
        display: flex;
        gap: 20px;
    }

    .AG-pane {
        flex: 1 1 0;
        min-width: 0;
    }
</style>
