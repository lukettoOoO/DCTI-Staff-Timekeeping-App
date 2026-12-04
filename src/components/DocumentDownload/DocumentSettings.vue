<!--
This is the DocumentSettings component. It handles the inputs for the username, academic rank, month, year, CRT number,
and optional Catholic Easter/Pentecost statutory holidays.
-->
<script setup lang="ts">
import { computed } from 'vue'

// props received from the parent view component
const props = defineProps<{
	documentUserName: string // the name to display on the document
	selectedRank: string // the currently selected rank (e.g. professor)
	customRank: string // custom rank if the user chooses 'other'
	crtNumber: string // the number of the document
	selectedMonth: number // the month index (0-11)
	selectedYear: number // the year of the document
	includeCatholicEaster: boolean // whether Catholic Easter/Pentecost holidays should also be excluded
	rankOptions: Array<{ label: string, value: string }> // choices for the rank dropdown
	monthOptions: Array<{ label: string, value: number }> // choices for the month dropdown
	yearOptions: number[] // choices for the year dropdown
}>()

// emits for two-way bindings (v-model)
const emit = defineEmits([
	'update:documentUserName',
	'update:selectedRank',
	'update:customRank',
	'update:crtNumber',
	'update:selectedMonth',
	'update:selectedYear',
	'update:includeCatholicEaster',
])

// two-way computed property for the user name input
const internalUserName = computed({
	get: () => props.documentUserName,
	set: (val) => emit('update:documentUserName', val),
})

// two-way computed property for the selected rank dropdown
const internalSelectedRank = computed({
	get: () => props.selectedRank,
	set: (val) => emit('update:selectedRank', val),
})

// two-way computed property for the custom rank text input
const internalCustomRank = computed({
	get: () => props.customRank,
	set: (val) => emit('update:customRank', val),
})

// two-way computed property for the crt number text input
const internalCrtNumber = computed({
	get: () => props.crtNumber,
	set: (val) => emit('update:crtNumber', val),
})

// two-way computed property for the month dropdown
const internalSelectedMonth = computed({
	get: () => props.selectedMonth,
	set: (val) => emit('update:selectedMonth', val),
})

// two-way computed property for the year dropdown
const internalSelectedYear = computed({
	get: () => props.selectedYear,
	set: (val) => emit('update:selectedYear', val),
})

// two-way computed property for the optional Catholic Easter/Pentecost checkbox
const internalIncludeCatholicEaster = computed({
	get: () => props.includeCatholicEaster,
	set: (val) => emit('update:includeCatholicEaster', val),
})
</script>

<template>
	<!-- container for the settings section -->
	<div :class="$style.settingsSection">
		<!-- section title -->
		<h3 style="margin-top: 0;">
			Document Settings
		</h3>
		<!-- helper explanation -->
		<p :class="$style.helperText">
			You can change the name, month, year, rank, or holiday options associated with the generated document.
		</p>
		<!-- wrapper for input fields layout -->
		<div :class="$style.settingsFlex">
			<!-- input group for the user name -->
			<div :class="$style.periodGroup" style="flex: 2; min-width: 250px;">
				<label for="doc-user-name" :class="$style.periodLabel">Name on Document</label>
				<input
					id="doc-user-name"
					v-model="internalUserName"
					type="text"
					placeholder="e.g. Ș.l. dr. ing. Ion Popescu"
					:class="$style.periodInput">
			</div>
			<!-- dropdown group for the academic rank -->
			<div :class="$style.periodGroup" style="flex: 2; min-width: 250px;">
				<label for="doc-academic-rank" :class="$style.periodLabel">Academic Rank</label>
				<select id="doc-academic-rank" v-model="internalSelectedRank" :class="$style.periodInput">
					<option v-for="option in rankOptions" :key="option.value" :value="option.value">
						{{ option.label }}
					</option>
				</select>
			</div>
			<!-- text input group for custom academic rank (shows only when 'other' is selected) -->
			<div v-if="internalSelectedRank === 'other'" :class="$style.periodGroup" style="flex: 2; min-width: 250px;">
				<label for="doc-custom-rank" :class="$style.periodLabel">Custom Rank</label>
				<input
					id="doc-custom-rank"
					v-model="internalCustomRank"
					type="text"
					:class="$style.periodInput"
					placeholder="e.g. Cercetător științific...">
			</div>
			<!-- input group for the crt number -->
			<div :class="$style.periodGroup" style="flex: 1; min-width: 100px;">
				<label for="doc-crt-number" :class="$style.periodLabel">Nr. Crt.</label>
				<input
					id="doc-crt-number"
					v-model="internalCrtNumber"
					type="text"
					:class="$style.periodInput">
			</div>
			<!-- dropdown group for the month of the document -->
			<div :class="$style.periodGroup" style="flex: 1; min-width: 150px;">
				<label for="doc-month" :class="$style.periodLabel">Month</label>
				<select id="doc-month" v-model="internalSelectedMonth" :class="$style.periodInput">
					<option v-for="option in monthOptions" :key="option.value" :value="option.value">
						{{ option.label }}
					</option>
				</select>
			</div>
			<!-- dropdown group for the year of the document -->
			<div :class="$style.periodGroup" style="flex: 1; min-width: 150px;">
				<label for="doc-year" :class="$style.periodLabel">Year</label>
				<select id="doc-year" v-model="internalSelectedYear" :class="$style.periodInput">
					<option v-for="year in yearOptions" :key="year" :value="year">
						{{ year }}
					</option>
				</select>
			</div>
		</div>

		<!-- optional Catholic Easter/Pentecost statutory holidays checkbox (disabled by default) -->
		<div :class="$style.checkboxSection">
			<label for="include-catholic-easter" :class="$style.checkboxLabel">
				<input
					id="include-catholic-easter"
					v-model="internalIncludeCatholicEaster"
					type="checkbox">
				<span>Include Catholic Easter &amp; Pentecost public holidays</span>
			</label>
			<p :class="$style.checkboxHint">
				Fixed Romanian legal holidays and Orthodox Easter/Pentecost holidays apply automatically. Enable this option only if Catholic Easter/Pentecost statutory days off also apply to your schedule.
			</p>
		</div>
	</div>
</template>

<style module>
/* wrapper style for the document settings card (Light & Dark theme compatible) */
.settingsSection {
	background-color: var(--color-background-dark, #f5f5f5);
	border: 1px solid var(--color-border, #ccc);
	border-radius: var(--border-radius-large, 8px);
	padding: 24px;
	margin-bottom: 24px;
	color: var(--color-main-text, #222);
}

/* helper paragraph styling */
.helperText {
	color: var(--color-text-maxcontrast, #555);
	font-size: 13px;
	margin-bottom: 16px;
}

/* flex container for the inputs */
.settingsFlex {
	display: flex;
	flex-wrap: wrap;
	gap: 24px;
}

/* wrapper group for input-label pair */
.periodGroup {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

/* styling for input labels */
.periodLabel {
	font-weight: bold;
	color: var(--color-main-text, #222);
}

/* styling for inputs and dropdown selects */
.periodInput {
	width: 100% !important;
	max-width: 100% !important;
	min-height: 40px;
	box-sizing: border-box;
	padding: 8px 32px 8px 12px !important;
	border-radius: 4px;
	border: 1px solid var(--color-border, #ccc);
	background: var(--color-main-background, #ffffff);
	color: var(--color-main-text, #222222);
}

/* divider and spacing for optional Catholic holiday toggle */
.checkboxSection {
	margin-top: 20px;
	padding-top: 16px;
	border-top: 1px solid var(--color-border, #dcdcdc);
}

.checkboxLabel {
	display: inline-flex;
	align-items: center;
	gap: 8px;
	font-weight: 600;
	cursor: pointer;
	color: var(--color-main-text, #222222);
}

.checkboxHint {
	margin: 6px 0 0 24px;
	font-size: 12px;
	color: var(--color-text-maxcontrast, #555555);
	line-height: 1.4;
}
</style>
