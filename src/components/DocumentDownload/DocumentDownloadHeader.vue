<!--
This component is the header of the document download page.
-->
<script setup lang="ts">
const props = defineProps<{
	user: string // the currently logged-in user's sanitized display name
}>()

// emits the "navigateBack" event when the user presses the "Back" button
const emit = defineEmits(['navigateBack'])
</script>

<template>
	<!-- container for the header -->
	<div :class="$style.header">
		<div>
			<!-- header title -->
			<h2>Generate & Download Documents</h2>

			<!-- displays the currently logged-in user -->
			<p>User: <strong>{{ props.user || 'Authenticated user' }}</strong></p>

			<!-- informational text -->
			<p :class="$style.infoText">
				ⓘ <strong>Info:</strong> Download your generated Excel files below. The data is pulled directly from your saved Timetable.
			</p>
		</div>

		<!-- back button -->
		<button class="button secondary" style="font-weight: bold; white-space: nowrap;" @click="emit('navigateBack')">
			&larr; Back: Timetable View
		</button>
	</div>
</template>

<style module>
/* styles for the header of the document download page */
.header {
	margin-bottom: 24px;
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	align-items: center;
	gap: 16px;
}

/* subtle informational subtitle style */
.infoText {
	color: var(--color-text-maxcontrast, #666);
	font-size: 13px;
	max-width: 600px;
	margin-top: 4px;
}
</style>
