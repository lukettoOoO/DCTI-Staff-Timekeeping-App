<template>
    <div :class="$style.settingsSection">
        <h3 style="margin-top: 0;">Document Settings</h3>
         <p style="color: #a1a1a1; font-size: 13px; margin-bottom: 16px;">
                You can change the name, month, or year associated with the generated document.
         </p>
        <div :class="$style.settingsFlex">
            <div :class="$style.periodGroup" style="flex: 2; min-width: 250px;">
                <label :class="$style.periodLabel">Name on Document</label>
                <input type="text" :class="$style.periodInput" v-model="internalUserName" />
            </div>
            <div :class="$style.periodGroup" style="flex: 2; min-width: 250px;">
                <label :class="$style.periodLabel">Academic Rank</label>
                <select :class="$style.periodInput" v-model="internalSelectedRank">
                    <option v-for="option in rankOptions" :key="option.value" :value="option.value">
                        {{ option.label }}
                    </option>
                </select>
            </div>
            <div v-if="internalSelectedRank === 'other'" :class="$style.periodGroup" style="flex: 2; min-width: 250px;">
                <label :class="$style.periodLabel">Custom Rank</label>
                <input type="text" :class="$style.periodInput" v-model="internalCustomRank" placeholder="e.g. Cercetător științific..." />
            </div>
            <div :class="$style.periodGroup" style="flex: 1; min-width: 100px;">
                <label :class="$style.periodLabel">Nr. Crt.</label>
                <input type="text" :class="$style.periodInput" v-model="internalCrtNumber" />
            </div>
            <div :class="$style.periodGroup" style="flex: 1; min-width: 150px;">
                <label :class="$style.periodLabel">Month</label>
                <select :class="$style.periodInput" v-model="internalSelectedMonth">
                    <option v-for="option in monthOptions" :key="option.value" :value="option.value">
                        {{ option.label }}
                    </option>
                </select>
            </div>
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

<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{
    documentUserName: string
    selectedRank: string
    customRank: string
    crtNumber: string
    selectedMonth: number
    selectedYear: number
    rankOptions: Array<{label: string, value: string}>
    monthOptions: Array<{label: string, value: number}>
    yearOptions: number[]
}>()

const emit = defineEmits([
    'update:documentUserName',
    'update:selectedRank',
    'update:customRank',
    'update:crtNumber',
    'update:selectedMonth',
    'update:selectedYear'
])

const internalUserName = computed({
    get: () => props.documentUserName,
    set: (val) => emit('update:documentUserName', val)
})

const internalSelectedRank = computed({
    get: () => props.selectedRank,
    set: (val) => emit('update:selectedRank', val)
})

const internalCustomRank = computed({
    get: () => props.customRank,
    set: (val) => emit('update:customRank', val)
})

const internalCrtNumber = computed({
    get: () => props.crtNumber,
    set: (val) => emit('update:crtNumber', val)
})

const internalSelectedMonth = computed({
    get: () => props.selectedMonth,
    set: (val) => emit('update:selectedMonth', val)
})

const internalSelectedYear = computed({
    get: () => props.selectedYear,
    set: (val) => emit('update:selectedYear', val)
})
</script>

<style module>
.settingsSection {
    background-color: var(--color-background-dark, #27272e);
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 8px);
    padding: 24px;
    margin-bottom: 24px;
}

.settingsFlex {
    display: flex;
    flex-wrap: wrap;
    gap: 24px;
}

.periodGroup {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.periodLabel {
    font-weight: bold;
    color: var(--color-main-text, #fff);
}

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
