<!--
This is the DocumentSettings component. It handles the inputs for the username, academic rank, month, year and CRT number.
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
    rankOptions: Array<{label: string, value: string}> // choices for the rank dropdown
    monthOptions: Array<{label: string, value: number}> // choices for the month dropdown
    yearOptions: number[] // choices for the year dropdown
}>()

// emits for two-way bindings (v-model)
const emit = defineEmits([
    'update:documentUserName',
    'update:selectedRank',
    'update:customRank',
    'update:crtNumber',
    'update:selectedMonth',
    'update:selectedYear'
])

// two-way computed property for the user name input
const internalUserName = computed({
    get: () => props.documentUserName,
    set: (val) => emit('update:documentUserName', val)
})

// two-way computed property for the selected rank dropdown
const internalSelectedRank = computed({
    get: () => props.selectedRank,
    set: (val) => emit('update:selectedRank', val)
})

// two-way computed property for the custom rank text input
const internalCustomRank = computed({
    get: () => props.customRank,
    set: (val) => emit('update:customRank', val)
})

// two-way computed property for the crt number text input
const internalCrtNumber = computed({
    get: () => props.crtNumber,
    set: (val) => emit('update:crtNumber', val)
})

// two-way computed property for the month dropdown
const internalSelectedMonth = computed({
    get: () => props.selectedMonth,
    set: (val) => emit('update:selectedMonth', val)
})

// two-way computed property for the year dropdown
const internalSelectedYear = computed({
    get: () => props.selectedYear,
    set: (val) => emit('update:selectedYear', val)
})
</script>

<template>
    <!-- container for the settings section -->
    <div :class="$style.settingsSection">
        <!-- section title -->
        <h3 style="margin-top: 0;">Document Settings</h3>
         <!-- helper explanation -->
         <p style="color: #a1a1a1; font-size: 13px; margin-bottom: 16px;">
                You can change the name, month, or year associated with the generated document.
         </p>
        <!-- wrapper for input fields layout -->
        <div :class="$style.settingsFlex">
            <!-- input group for the user name -->
            <div :class="$style.periodGroup" style="flex: 2; min-width: 250px;">
                <label :class="$style.periodLabel">Name on Document</label>
                <input type="text" :class="$style.periodInput" v-model="internalUserName" />
            </div>
            <!-- dropdown group for the academic rank -->
            <div :class="$style.periodGroup" style="flex: 2; min-width: 250px;">
                <label :class="$style.periodLabel">Academic Rank</label>
                <select :class="$style.periodInput" v-model="internalSelectedRank">
                    <option v-for="option in rankOptions" :key="option.value" :value="option.value">
                        {{ option.label }}
                    </option>
                </select>
            </div>
            <!-- text input group for custom academic rank (shows only when 'other' is selected) -->
            <div v-if="internalSelectedRank === 'other'" :class="$style.periodGroup" style="flex: 2; min-width: 250px;">
                <label :class="$style.periodLabel">Custom Rank</label>
                <input type="text" :class="$style.periodInput" v-model="internalCustomRank" placeholder="e.g. Cercetător științific..." />
            </div>
            <!-- input group for the crt number -->
            <div :class="$style.periodGroup" style="flex: 1; min-width: 100px;">
                <label :class="$style.periodLabel">Nr. Crt.</label>
                <input type="text" :class="$style.periodInput" v-model="internalCrtNumber" />
            </div>
            <!-- dropdown group for the month of the document -->
            <div :class="$style.periodGroup" style="flex: 1; min-width: 150px;">
                <label :class="$style.periodLabel">Month</label>
                <select :class="$style.periodInput" v-model="internalSelectedMonth">
                    <option v-for="option in monthOptions" :key="option.value" :value="option.value">
                        {{ option.label }}
                    </option>
                </select>
            </div>
            <!-- dropdown group for the year of the document -->
            <div :class="$style.periodGroup" style="flex: 1; min-width: 150px;">
                <label :class="$style.periodLabel">Year</label>
                <select :class="$style.periodInput" v-model="internalSelectedYear">
                    <option v-for="year in yearOptions" :key="year" :value="year">
                        {{ year }}
                    </option>
                </select>
            </div>
        </div>
    </div>
</template>

<style module>
/* wrapper style for the document settings card */
.settingsSection {
    background-color: var(--color-background-dark, #27272e);
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 8px);
    padding: 24px;
    margin-bottom: 24px;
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
    color: var(--color-main-text, #fff);
}

/* styling for inputs and dropdown selects */
.periodInput {
    width: 100% !important;
    max-width: 100% !important; 
    min-height: 40px;
    box-sizing: border-box;
    padding: 8px 32px 8px 12px !important; 
    border-radius: 4px;
    border: 1px solid var(--color-border, #444);
    background: var(--color-main-background, #181822);
    color: var(--color-main-text, #fff);
}
</style>
