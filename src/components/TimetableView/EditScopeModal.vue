<!--
This is the EditScopeModal component.
It is used to select the scope of an edit or deletion operation on activities.
-->
<script setup lang="ts">
import { ref, watch, nextTick, onBeforeUnmount } from 'vue'

const props = defineProps<{
	show: boolean // determines whether the modal is visible
	courseToDelete: boolean // determines whether the modal is used for deletion or editing
	isSaving?: boolean // determines whether an edit or deletion request is currently saving
}>()

const emit = defineEmits(['confirm', 'cancel']) // emits 'confirm' and 'cancel' events to the parent component

const primaryBtnRef = ref<HTMLButtonElement | null>(null) // ref used to autofocus the primary action button on open

/**
 * Handles Escape key cancellation when the modal is visible and not saving.
 * @param event - Native KeyboardEvent from the window listener.
 */
function handleKeyDown(event: KeyboardEvent): void {
	if (event.key === 'Escape' && props.show && !props.isSaving) {
		emit('cancel')
	}
}

// attach/detach Escape listener and move focus into the modal when shown
watch(() => props.show, async (isVisible) => {
	if (isVisible) {
		window.addEventListener('keydown', handleKeyDown)
		await nextTick()
		primaryBtnRef.value?.focus()
	} else {
		window.removeEventListener('keydown', handleKeyDown)
	}
})

onBeforeUnmount(() => {
	window.removeEventListener('keydown', handleKeyDown)
})
</script>

<template>
	<!-- modal overlay wrapper; clicking backdrop cancels when idle -->
	<div v-if="show" :class="$style.modalOverlay" @click.self="!isSaving && emit('cancel')">
		<!-- modal dialog box container -->
		<div
			:class="$style.modalContent"
			role="dialog"
			aria-modal="true"
			aria-labelledby="edit-scope-modal-title">
			<!-- modal header -->
			<h3 id="edit-scope-modal-title" style="margin-top: 0;">
				{{ courseToDelete ? 'Delete Scope' : 'Apply Edit Scope' }}
			</h3>
			<!-- modal description -->
			<p :class="$style.description">
				Choose whether this change should apply only to the current week or to all weeks.
			</p>

			<div :class="$style.scopeChoices">
				<!-- scope action buttons -->
				<!-- primary button for current week scope -->
				<button
					ref="primaryBtnRef"
					type="button"
					class="button primary"
					:disabled="isSaving"
					@click="emit('confirm', 'current')">
					{{ isSaving ? 'Applying...' : 'Apply to current week only' }}
				</button>
				<!-- secondary button for all weeks scope -->
				<button
					type="button"
					:class="courseToDelete ? 'button error' : 'button'"
					:disabled="isSaving"
					@click="emit('confirm', 'all')">
					{{ isSaving ? 'Applying...' : 'Apply to all weeks' }}
				</button>
			</div>

			<!-- action button container at the bottom -->
			<div :class="$style.modalActions">
				<!-- back button to return to the previous step -->
				<button
					type="button"
					class="button"
					:disabled="isSaving"
					@click="emit('cancel')">
					Back
				</button>
			</div>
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

/* modal dialog box container (theme-adaptive Light & Dark) */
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

.description {
	margin-top: 0;
	color: var(--color-text-maxcontrast, #555555);
	line-height: 1.5;
}

/* container for the scope action buttons */
.scopeChoices {
	display: flex;
	gap: 12px;
	flex-wrap: wrap;
	margin: 18px 0 8px;
}

.scopeChoices button {
	flex: 1;
	min-width: 180px;
}

/* action button container at the bottom */
.modalActions {
	display: flex;
	gap: 12px;
	margin-top: 24px;
	justify-content: flex-end;
}
</style>
