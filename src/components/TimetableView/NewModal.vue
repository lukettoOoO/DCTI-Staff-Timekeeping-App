<!-- This is the NewModal component. It is used to add or edit an activity in the calendar.
It allows the user to select the activity type, location, day and time.
It also allows the user to select the scope of the activity, i.e., if it should be applied only to the current week or to all weeks.
-->
<script setup lang="ts">
import { computed, ref, watch, nextTick, onBeforeUnmount } from 'vue'
import { availableHours, activityTypeGroups, getActivityTypeLabel } from '../../constants/activities'
import type { Course } from '../../utils/activityUtils'
import { calculateDuration } from '../../utils/activityUtils'

const props = defineProps<{
	show: boolean // determines if the modal is visible
	editingCourse: boolean // determines if we are editing an existing course (edit mode or not)
	activity: Partial<Course> // the course to be edited or a new course
	selectedEditScope: string // the scope of the edit: current week or all weeks
	validDaysForCurrentWeek: string[] // the valid days for the current week
	isSaving?: boolean // determines if the course is being saved
}>()

// emits the following events:
// 'update:activity': updates the activity object in the parent component
// 'update:selectedEditScope': updates the selected edit scope in the parent component
// 'save': saves the activity in the parent component
// 'close': closes the modal in the parent component
// 'delete': deletes the activity in the parent component
const emit = defineEmits(['update:activity', 'update:selectedEditScope', 'save', 'close', 'delete'])

const nameInputRef = ref<HTMLInputElement | null>(null) // input ref used for keyboard autofocus when modal opens

// the activity object, it receives its properties as a prop from the parent component and every time it is updated,
// it emits the 'update:activity' event to the parent component, which in turn updates its activity object
const activity = computed({
	get: () => props.activity,
	set: (value) => emit('update:activity', value),
})

/**
 * Updates the selected edit scope and emits the 'update:selectedEditScope' event to the parent component.
 * @param scope - The scope of the edit: current week or all weeks.
 */
function updateScope(scope: string): void {
	emit('update:selectedEditScope', scope)
}

/**
 * Recalculates the duration in hours of the activity and emits the 'update:activity' event to the parent component.
 */
function recalculateDuration(): void {
	const act = { ...activity.value }
	act.duration_hours = calculateDuration(act.start_time, act.end_time)
	emit('update:activity', act)
}

/**
 * Closes the modal on Escape when not actively saving.
 * @param event - Native KeyboardEvent from the window listener.
 */
function handleKeyDown(event: KeyboardEvent): void {
	if (event.key === 'Escape' && props.show && !props.isSaving) {
		emit('close')
	}
}

// attach/detach Escape listener and focus the Activity Name field when opening
watch(() => props.show, async (isVisible) => {
	if (isVisible) {
		window.addEventListener('keydown', handleKeyDown)
		await nextTick()
		nameInputRef.value?.focus()
	} else {
		window.removeEventListener('keydown', handleKeyDown)
	}
})

onBeforeUnmount(() => {
	window.removeEventListener('keydown', handleKeyDown)
})
</script>

<template>
	<!-- modal overlay container; clicking backdrop closes when idle -->
	<div v-if="show" :class="$style.modalOverlay" @click.self="!isSaving && emit('close')">
		<div
			:class="$style.modalContent"
			role="dialog"
			aria-modal="true"
			aria-labelledby="new-modal-title">
			<form @submit.prevent="!isSaving && emit('save')">
				<!-- header showing either edit or add mode -->
				<h3 id="new-modal-title" style="margin-top: 0; margin-bottom: 12px;">
					{{ editingCourse ? 'Edit Activity' : 'Add Activity' }}
				</h3>

				<!-- scope toggle segmented control -->
				<div :class="$style.scopeToggleWrapper">
					<div
						role="button"
						tabindex="0"
						:class="[$style.scopeOption, selectedEditScope === 'current' ? $style.scopeOptionActive : '']"
						@click="updateScope('current')"
						@keydown.enter.prevent="updateScope('current')"
						@keydown.space.prevent="updateScope('current')">
						Current week only
					</div>
					<div
						role="button"
						tabindex="0"
						:class="[$style.scopeOption, selectedEditScope === 'all' ? $style.scopeOptionActive : '']"
						@click="updateScope('all')"
						@keydown.enter.prevent="updateScope('all')"
						@keydown.space.prevent="updateScope('all')">
						All weeks
					</div>
				</div>

				<!-- subtle helper note clarifying recurrence scope when 'All weeks' is selected -->
				<p v-if="selectedEditScope === 'all'" :class="$style.scopeHelperNote">
					{{ editingCourse
						? 'Applies to all linked weeks of this recurring series.'
						: 'Applies for 6 consecutive months starting from the selected calendar month.' }}
				</p>

				<!-- text input for activity name -->
				<div :class="$style.inputGroup">
					<label for="new-modal-activity-name">Activity Name:</label>
					<input
						id="new-modal-activity-name"
						ref="nameInputRef"
						v-model="activity.activity"
						type="text"
						placeholder="e.g. Consultation hours">
				</div>

				<!-- text input for location -->
				<div :class="$style.inputGroup">
					<label for="new-modal-location">Location:</label>
					<input
						id="new-modal-location"
						v-model="activity.location"
						type="text"
						placeholder="e.g. B515">
				</div>

				<!-- dropdown selector for activity type -->
				<div :class="$style.inputGroup">
					<label for="new-modal-type">Activity Type:</label>
					<select id="new-modal-type" v-model="activity.type">
						<optgroup v-for="group in activityTypeGroups" :key="group.label" :label="group.label">
							<option v-for="t in group.options" :key="t" :value="t">
								{{ getActivityTypeLabel(t) }}
							</option>
						</optgroup>
					</select>
				</div>

				<!-- day, start time, and end time selectors -->
				<div style="display: flex; gap: 8px; margin-top: 12px;">
					<div :class="$style.inputGroup" style="margin-top: 0; flex: 1;">
						<label for="new-modal-day">Day:</label>
						<select id="new-modal-day" v-model="activity.day">
							<option v-for="d in validDaysForCurrentWeek" :key="d" :value="d">
								{{ d }}
							</option>
						</select>
					</div>

					<div :class="$style.inputGroup" style="margin-top: 0; flex: 1;">
						<label for="new-modal-start">Start Time:</label>
						<select id="new-modal-start" v-model="activity.start_time" @change="recalculateDuration">
							<option v-for="h in availableHours" :key="h" :value="h">
								{{ h }}
							</option>
						</select>
					</div>

					<div :class="$style.inputGroup" style="margin-top: 0; flex: 1;">
						<label for="new-modal-end">End Time:</label>
						<select id="new-modal-end" v-model="activity.end_time" @change="recalculateDuration">
							<option v-for="h in availableHours" :key="h" :value="h">
								{{ h }}
							</option>
						</select>
					</div>
				</div>

				<!-- duration field (readonly) -->
				<div :class="$style.inputGroup">
					<label for="new-modal-duration">Duration (hours):</label>
					<input
						id="new-modal-duration"
						type="number"
						:value="activity.duration_hours"
						readonly
						disabled>
				</div>

				<!-- action buttons for save, cancel, and delete -->
				<div :class="$style.modalActions">
					<button
						v-if="editingCourse"
						type="button"
						class="button error"
						style="margin-right: auto;"
						:disabled="isSaving"
						@click="emit('delete')">
						Delete
					</button>
					<button type="submit" class="button primary" :disabled="isSaving">
						{{ isSaving ? 'Saving...' : 'Save' }}
					</button>
					<button
						type="button"
						class="button"
						:disabled="isSaving"
						@click="emit('close')">
						Cancel
					</button>
				</div>
			</form>
		</div>
	</div>
</template>

<style module>
/* semi-transparent full-screen overlay */
.modalOverlay {
	position: fixed;
	top: 0; inset-inline-start: 0; width: 100vw; height: 100vh;
	background: rgba(0, 0, 0, 0.5);
	display: flex;
	justify-content: center;
	align-items: center;
	z-index: 1000;
}

/* modal container box styling (theme-adaptive Light & Dark) */
.modalContent {
	background: var(--color-main-background, #ffffff);
	color: var(--color-main-text, #222222);
	padding: 24px;
	border-radius: var(--border-radius-large, 8px);
	width: 420px;
	max-width: calc(100vw - 32px);
	border: 1px solid var(--color-border, #dcdcdc);
	box-shadow: 0 4px 12px var(--color-box-shadow, rgba(0, 0, 0, 0.25));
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
	border: 1px solid var(--color-border, #ccc);
	background: var(--color-main-background, #ffffff);
	color: var(--color-main-text, #222222);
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
	color: var(--color-text-maxcontrast, #a1a1a1);
	transition: all 0.2s;
	font-weight: bold;
	user-select: none;
}

/* active scope option highlight using nextcloud theme color */
.scopeOptionActive {
	background-color: var(--color-primary-element, #0082c9);
	color: #ffffff;
}

/* compact helper text explaining the 6-month / series span under the scope toggle */
.scopeHelperNote {
	margin: -6px 0 8px;
	font-size: 12px;
	line-height: 1.35;
	color: var(--color-text-maxcontrast, #666);
}

/* layout for modal buttons at the bottom */
.modalActions {
	display: flex;
	gap: 12px;
	margin-top: 24px;
	justify-content: flex-end;
}
</style>
