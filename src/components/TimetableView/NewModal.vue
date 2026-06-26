<!-- This is the NewModal component. It is used to add or edit an activity in the calendar. 
It allows the user to select the activity type, location, day and time.
It also allows the user to select the scope of the activity, i.e., if it should be applied only to the current week or to all weeks.
-->
<script setup lang="ts">
import { computed } from 'vue'
import { availableHours, activityTypeGroups, getActivityTypeLabel } from '../../constants/activities'
import type { Course } from '../../utils/activityUtils'
import { calculateDuration } from '../../utils/activityUtils'

const props = defineProps<{
    show: boolean, // determines if the modal is visible
    editingCourse: boolean, // determines if we are editing an existing course (edit mode or not)
    activity: Partial<Course>, // the course to be edited or a new course
    selectedEditScope: string, // the scope of the edit: current week or all weeks
    validDaysForCurrentWeek: string[], // the valid days for the current week
    isSaving?: boolean // determines if the course is being saved
}>()

// emits the following events:
// 'update:activity': updates the activity object in the parent component
// 'update:selectedEditScope': updates the selected edit scope in the parent component
// 'save': saves the activity in the parent component
// 'close': closes the modal in the parent component
const emit = defineEmits(['update:activity', 'update:selectedEditScope', 'save', 'close'])

// the activity object, it receives its properties as a prop from the parent component and everytime it is updated,
// it emits the 'update:activity' event to the parent component, which in turn updates its activity object
const activity = computed({
    get: () => props.activity,
    set: (value) => emit('update:activity', value)
})

/**
 * Updates the selected edit scope and emits the 'update:selectedEditScope' event to the parent component
 * @param scope - The scope of the edit: current week or all weeks
 */
function updateScope(scope: string) {
    emit('update:selectedEditScope', scope)
}

/**
 * Recalculates the duration in hours of the activity and emits the 'update:activity' event to the parent component
 */
function recalculateDuration() {
    const act = { ...activity.value }
    act.duration_hours = calculateDuration(act.start_time, act.end_time)
    emit('update:activity', act)
}
</script>

<template>
    <!-- modal overlay container -->
    <div v-if="show" :class="$style.modalOverlay">
        <div :class="$style.modalContent">
            <!-- header showing either edit or add mode -->
            <h3 style="margin-top: 0; margin-bottom: 12px;">{{ editingCourse ? 'Edit Activity' : 'Add Activity' }}</h3>

            <!-- scope toggle segmented control -->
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

            <!-- text input for activity name -->
            <div :class="$style.inputGroup">
                <label>Activity Name:</label>
                <input type="text" v-model="activity.activity" placeholder="e.g. Consultation hours" />
            </div>

            <!-- text input for location -->
            <div :class="$style.inputGroup">
                <label>Location:</label>
                <input type="text" v-model="activity.location" placeholder="e.g. B515" />
            </div>

            <!-- dropdown selector for activity type -->
            <div :class="$style.inputGroup">
                <label>Activity Type:</label>
                <select v-model="activity.type">
                    <optgroup v-for="group in activityTypeGroups" :key="group.label" :label="group.label">
                        <option v-for="t in group.options" :key="t" :value="t">{{ getActivityTypeLabel(t) }}</option>
                    </optgroup>
                </select>
            </div>

            <!-- day, start time, and end time selectors -->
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

            <!-- duration field (readonly) -->
            <div :class="$style.inputGroup">
                <label>Duration (hours):</label>
                <input type="number" :value="activity.duration_hours" readonly disabled/>
            </div>

            <!-- action buttons for save and cancel -->
            <div :class="$style.modalActions">
                <button class="button primary" :disabled="isSaving" @click="$emit('save')">
                    {{ isSaving ? 'Saving...' : 'Save' }}
                </button>
                <button class="button" :disabled="isSaving" @click="$emit('close')">Cancel</button>
            </div>
        </div>
    </div>
</template>

<style module>
/* semi-transparent full-screen overlay */
.modalOverlay {
    position: fixed;
    top: 0; left: 0; width: 100vw; height: 100vh;
    background: rgba(0,0,0,0.5);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 1000;
}

/* modal container box styling */
.modalContent {
    background: var(--color-main-background, #181822);
    padding: 24px;
    border-radius: 8px;
    width: 400px;
    border: 1px solid var(--color-border, #444);
    box-shadow: 0 4px 6px rgba(0,0,0,0.3);
}

/* layout for input fields with vertical labels */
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

/* segment control style for scope toggle buttons */
.scopeToggleWrapper {
    display: flex;
    background-color: var(--color-background-dark, #27272e);
    border: 1px solid var(--color-border, #444);
    border-radius: 6px;
    overflow: hidden;
    margin-bottom: 12px;
}

/* basic style for scope toggle options */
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

/* active scope option highlight using nextcloud theme color */
.scopeOptionActive {
    background-color: var(--color-primary, #0082c9);
    color: #fff;
}

/* layout for modal buttons at the bottom */
.modalActions {
    display: flex;
    gap: 12px;
    margin-top: 24px;
    justify-content: flex-end;
}
</style>
