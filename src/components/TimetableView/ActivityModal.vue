<template>
    <div v-if="show" :class="$style.modalOverlay">
        <div :class="$style.modalContent">
            <h3 style="margin-top: 0; margin-bottom: 12px;">{{ editingCourse ? 'Edit Activity' : 'Add Activity' }}</h3>

            <!-- Scope Toggle Segmented Control -->
            <div :class="$style.scopeToggleWrapper">
                <div 
                    :class="[$style.scopeOption, selectedEditScope === 'current' ? $style.scopeOptionActive : '']"
                    @click="updateScope('current')"
                >
                    Current week only
                </div>
                <div 
                    :class="[$style.scopeOption, selectedEditScope === 'all' ? $style.scopeOptionActive : '']"
                    @click="updateScope('all')"
                >
                    All weeks
                </div>
            </div>

            <div :class="$style.inputGroup">
                <label>Activity Name:</label>
                <input type="text" v-model="activity.activity" placeholder="e.g. Consultation hours" />
            </div>

            <div :class="$style.inputGroup">
                <label>Location:</label>
                <input type="text" v-model="activity.location" placeholder="e.g. B515" />
            </div>

            <div :class="$style.inputGroup">
                <label>Activity Type:</label>
                <select v-model="activity.type">
                    <optgroup v-for="group in activityTypeGroups" :key="group.label" :label="group.label">
                        <option v-for="t in group.options" :key="t" :value="t">{{ getActivityTypeLabel(t) }}</option>
                    </optgroup>
                </select>
            </div>

            <div style="display: flex; gap: 8px; margin-top: 12px;">
                <div :class="$style.inputGroup" style="margin-top: 0; flex: 1;">
                    <label>Day:</label>
                    <select v-model="activity.day">
                        <option v-for="d in validDaysForCurrentWeek" :key="d" :value="d">{{ d }}</option>
                    </select>
                </div>

                <div :class="$style.inputGroup" style="margin-top: 0; flex: 1;">
                    <label>Start Time:</label>
                    <select v-model="activity.start_time" @change="recalculateDuration">
                        <option v-for="h in availableHours" :key="h" :value="h">{{ h }}</option>
                    </select>
                </div>

                <div :class="$style.inputGroup" style="margin-top: 0; flex: 1;">
                    <label>End Time:</label>
                    <select v-model="activity.end_time" @change="recalculateDuration">
                        <option v-for="h in availableHours" :key="h" :value="h">{{ h }}</option>
                    </select>
                </div>
            </div>

            <div :class="$style.inputGroup">
                <label>Duration (hours):</label>
                <input type="number" :value="activity.duration_hours" readonly disabled/>
            </div>

            <div :class="$style.modalActions">
                <button class="button primary" :disabled="isSaving" @click="$emit('save')">
                    {{ isSaving ? 'Saving...' : 'Save' }}
                </button>
                <button class="button" :disabled="isSaving" @click="$emit('close')">Cancel</button>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { availableHours, activityTypeGroups, getActivityTypeLabel } from '../../constants/activities'
import type { Course } from '../../utils/activityUtils'
import { calculateDuration } from '../../utils/activityUtils'

const props = defineProps<{
    show: boolean,
    editingCourse: boolean,
    activity: Partial<Course>,
    selectedEditScope: string,
    validDaysForCurrentWeek: string[],
    isSaving?: boolean
}>()

const emit = defineEmits(['update:activity', 'update:selectedEditScope', 'save', 'close'])

const activity = computed({
    get: () => props.activity,
    set: (value) => emit('update:activity', value)
})

function updateScope(scope: string) {
    emit('update:selectedEditScope', scope)
}

function recalculateDuration() {
    const act = { ...activity.value }
    act.duration_hours = calculateDuration(act.start_time, act.end_time)
    emit('update:activity', act)
}
</script>

<style module>
.modalOverlay {
    position: fixed;
    top: 0; left: 0; width: 100vw; height: 100vh;
    background: rgba(0,0,0,0.5);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 1000;
}

.modalContent {
    background: var(--color-main-background, #181822);
    padding: 24px;
    border-radius: 8px;
    width: 400px;
    border: 1px solid var(--color-border, #444);
    box-shadow: 0 4px 6px rgba(0,0,0,0.3);
}

.inputGroup {
    margin-top: 12px;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.inputGroup input, .inputGroup select {
    width: 100%;
    box-sizing: border-box;
    padding: 8px;
    border-radius: 4px;
    border: 1px solid var(--color-border, #444);
    background: var(--color-background-dark, #27272e);
    color: var(--color-main-text, #fff);
}

.scopeToggleWrapper {
    display: flex;
    background-color: var(--color-background-dark, #27272e);
    border: 1px solid var(--color-border, #444);
    border-radius: 6px;
    overflow: hidden;
    margin-bottom: 12px;
}

.scopeOption {
    flex: 1;
    text-align: center;
    padding: 8px 12px;
    font-size: 13px;
    cursor: pointer;
    color: #a1a1a1;
    transition: all 0.2s;
    font-weight: bold;
}

.scopeOptionActive {
    background-color: var(--color-primary, #0082c9);
    color: #fff;
}

.modalActions {
    display: flex;
    gap: 12px;
    margin-top: 24px;
    justify-content: flex-end;
}
</style>
