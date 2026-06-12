<template>
    <div :class="$style.settingsSection">
        <h3 style="margin-top: 0;">Leave Periods</h3>

        <div :class="$style.settingsFlex">
        </div>

        <div v-for="(leave, index) in internalLeavePeriods" :key="index" :class="$style.leaveItem">
            <input type="date" v-model="leave.start" :class="$style.periodInput" />
            <span style="color: white; margin: 0 8px;">to</span>
            <input type="date" v-model="leave.end" :class="$style.periodInput" />
            <button class="button error" @click="removeLeavePeriod(index)" style="margin-left: 12px;" title="Delete row">✖</button>
        </div>
        
        <button class="button" @click="addLeavePeriod" style="margin-top: 8px;">
            &plus; Add Leave Period
        </button>
    </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{
    leavePeriods: Array<{start: string, end: string}>
}>()

const emit = defineEmits([
    'update:leavePeriods'
])



const internalLeavePeriods = computed({
    get: () => props.leavePeriods,
    set: (val) => emit('update:leavePeriods', val)
})

function addLeavePeriod() {
    const updated = [...internalLeavePeriods.value]
    updated.push({ start: '', end: '' })
    internalLeavePeriods.value = updated
}

function removeLeavePeriod(index: number) {
    const updated = [...internalLeavePeriods.value]
    updated.splice(index, 1)
    internalLeavePeriods.value = updated
}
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

.leaveItem {
    display: flex;
    align-items: center;
    margin-bottom: 12px;
}
</style>
