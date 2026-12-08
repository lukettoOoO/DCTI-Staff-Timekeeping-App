<!--- This is the root component of the Vue.js frontend. It acts as a container and a navigation router between 3 main panels and the sidebar.-->
<script setup lang="ts">
import NcAppContent from '@nextcloud/vue/components/NcAppContent' // nextcloud Vue layout component for the main app content area wrapper
import NcContent from '@nextcloud/vue/components/NcContent' // nextcloud Vue main container layout for sidebar and content
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation' // nextcloud Vue layout component for left-side navigation sidebar
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem' // nextcloud Vue component for sidebar navigation items
import UploadIcon from 'vue-material-design-icons/Upload.vue' // SVG icon for the upload navigation item
import CalendarMonthIcon from 'vue-material-design-icons/CalendarMonth.vue' // SVG icon for the calendar view navigation item
import DownloadIcon from 'vue-material-design-icons/Download.vue' // SVG icon for the document download navigation item
import { ref, onMounted, watch } from 'vue' // vue 3 composition APIs for reactivity, lifecycle, and side-effects

import TimetableData from './TimetableData.vue' // view component for uploading and parsing the Excel timetable
import TimetableView from './TimetableView.vue' // view component displaying the main calendar grid and logged activities
import DocumentDownload from './DocumentDownload.vue' // view component for exporting and downloading generated Excel documents
import { loadCurrentUserIdentity, sanitizeDisplayName, type Course } from '../utils/activityUtils'

/**
 * Reads a number from localStorage and clamps it within [min, max].
 * @param key - Key of the value to read from localStorage.
 * @param fallback - Fallback value to return if the value is not found or not within [min, max].
 * @param min - Minimum allowed integer value.
 * @param max - Maximum allowed integer value.
 * @return Validated integer value.
 */
function readStoredNumber(key: string, fallback: number, min: number, max: number): number {
	const storedValue = Number.parseInt(localStorage.getItem(key) ?? '', 10) // parse the stored string from localStorage as base-10 integer
	if (!Number.isFinite(storedValue) || storedValue < min || storedValue > max) { // fallback if missing, NaN, or outside the allowed [min, max] bounds
		return fallback
	}
	return storedValue // return validated numeric value
}

const now = new Date()
// load the authenticated user's UID and UUID-safe displayName via Nextcloud initial state (replaces legacy window.OC.getCurrentUser)
const initialIdentity = loadCurrentUserIdentity()

const activeTab = ref<string>('data') // "data" (default), "view", or "download"
const isSidebarHidden = ref<boolean>(false) // "false" (default) or "true" (hidden)
const selectedMonth = ref<number>(readStoredNumber('dcti_selected_month', now.getMonth(), 0, 11)) // 0 to 11
const selectedYear = ref<number>(readStoredNumber('dcti_selected_year', now.getFullYear(), 2000, 2100)) // selected year (defaults to stored or current year)
const extractedCourses = ref<Course[]>([]) // array of extracted courses from the uploaded Excel timetable
const hasPendingImport = ref<boolean>(false) // tracks whether extractedCourses has new/updated rows awaiting import into TimetableView
const loggedInUserUid = ref<string>(initialIdentity.uid) // internal Nextcloud/AD UID (kept internal so AD UUIDs are never shown as names)
const loggedInUser = ref<string>(initialIdentity.displayName) // the logged-in user's sanitized display name

// persist active tab in localStorage so that it remains consistent across page reloads
watch(activeTab, (newTab) => {
	localStorage.setItem('dcti_active_tab', newTab)
})

// persist the selected month in the calendar grid so that if the user navigates away and comes back, it remembers the month
watch(selectedMonth, (newMonth) => {
	localStorage.setItem('dcti_selected_month', String(newMonth))
})

// persist the selected year in the calendar grid so that if the user navigates away and comes back, it remembers the year
watch(selectedYear, (newYear) => {
	localStorage.setItem('dcti_selected_year', String(newYear))
})

// on component mount, check if there's a saved active tab in localStorage and set it
onMounted(() => {
	// set active tab
	const savedTab = localStorage.getItem('dcti_active_tab')
	if (savedTab === 'data' || savedTab === 'view' || savedTab === 'download') {
		activeTab.value = savedTab
	}
})

/**
 * Hides the sidebar by adding the 'dcti-hide-sidebar' class to the body element and setting the isSidebarHidden reactive variable to true.
 */
function hideSidebar(): void {
	document.body.classList.add('dcti-hide-sidebar')
	isSidebarHidden.value = true
}

/**
 * Opens the sidebar by removing the 'dcti-hide-sidebar' class from the body element and setting the isSidebarHidden reactive variable to false.
 */
function openSidebar(): void {
	document.body.classList.remove('dcti-hide-sidebar')
	isSidebarHidden.value = false
}

/**
 * Toggles the sidebar by checking the value of the isSidebarHidden reactive variable.
 * If the sidebar is hidden, it opens it by calling openSidebar().
 * If the sidebar is not hidden, it hides it by calling hideSidebar().
 */
function toggleSidebar(): void {
	if (isSidebarHidden.value) {
		openSidebar()
	} else {
		hideSidebar()
	}
}

/**
 * Updates extractedCourses when modified in TimetableData (upload, claim/unclaim, edit, add, delete)
 * and marks the batch as pending auto-import for the next visit to TimetableView.
 * @param updatedCourses - Updated array of extracted courses.
 */
function handleExtractedCoursesUpdate(updatedCourses: Course[]): void {
	extractedCourses.value = updatedCourses
	hasPendingImport.value = true
}

/**
 * Syncs the sanitized display name returned by the upload endpoint and collapses the sidebar
 * so the extracted courses table has full horizontal room.
 * @param uploadedUser - Optional sanitized display name from the upload response.
 */
function handleFileUploaded(uploadedUser?: string): void {
	if (uploadedUser) {
		const safeName = sanitizeDisplayName(uploadedUser, loggedInUserUid.value)
		if (safeName !== '') {
			loggedInUser.value = safeName
		}
	}
	hideSidebar()
}

// handlers for custom events emitted by child components to navigate between views
/**
 * Handles the navigation to the view tab.
 * If the data payload contains courses, it updates extractedCourses and marks them pending import.
 * If the data payload contains the user's name, it sanitizes and updates the loggedInUser ref.
 * Preserves the user's selected month/year and extracted courses across tab switches, then opens the sidebar.
 * @param dataPayload - Optional data payload containing the courses and/or the logged-in user's name.
 * @param dataPayload.courses - Optional array of extracted/claimed courses to import.
 * @param dataPayload.user - Optional sanitized display name returned after Excel upload.
 */
function handleGoToView(dataPayload?: { courses?: Course[], user?: string }): void {
	if (dataPayload?.courses) {
		extractedCourses.value = dataPayload.courses
		hasPendingImport.value = true
	}
	if (dataPayload?.user) {
		const safeName = sanitizeDisplayName(dataPayload.user, loggedInUserUid.value)
		if (safeName !== '') {
			loggedInUser.value = safeName
		}
	}
	activeTab.value = 'view'

	openSidebar()
}

/**
 * Handles the navigation to the download tab.
 * It updates the selected month and year if the data payload contains them, sets the active tab to 'download', and opens the sidebar.
 * @param dataPayload - Optional data payload containing the selected month and/or year.
 * @param dataPayload.month - Optional 0-based selected month index.
 * @param dataPayload.year - Optional selected calendar year.
 */
function handleGoToDownload(dataPayload?: { month?: number, year?: number }): void {
	if (dataPayload) {
		if (dataPayload.month !== undefined) selectedMonth.value = dataPayload.month
		if (dataPayload.year !== undefined) selectedYear.value = dataPayload.year
	}
	activeTab.value = 'download'
	openSidebar()
}

/**
 * Handles the navigation to the timetable upload tab.
 * Sets the active tab to 'data' and opens the sidebar.
 */
function handleGoToUpload(): void {
	activeTab.value = 'data'
	openSidebar()
}
</script>

<template>
	<!-- app content using custom Nextcloud components -->
	<NcContent app-name="dctistafftimekeepingapp">
		<!-- navigation sidebar, hidden when isSidebarHidden is true -->
		<NcAppNavigation v-show="!isSidebarHidden">
			<!-- upload view navigation item -->
			<NcAppNavigationItem
				id="nav-data"
				name="Timetable file upload"
				:active="activeTab === 'data'"
				@click="activeTab = 'data'">
				<template #icon>
					<UploadIcon :size="20" />
				</template>
			</NcAppNavigationItem>
			<!-- calendar view navigation item -->
			<NcAppNavigationItem
				id="nav-view"
				name="Timetable view"
				:active="activeTab === 'view'"
				@click="handleGoToView()">
				<template #icon>
					<CalendarMonthIcon :size="20" />
				</template>
			</NcAppNavigationItem>
			<!-- document download view navigation item -->
			<NcAppNavigationItem
				id="nav-download"
				name="Document download"
				:active="activeTab === 'download'"
				@click="activeTab = 'download'">
				<template #icon>
					<DownloadIcon :size="20" />
				</template>
			</NcAppNavigationItem>
		</NcAppNavigation>

		<!-- main app content area -->
		<NcAppContent>
			<!-- custom toggle button to show sidebar when it is hidden -->
			<button
				v-if="isSidebarHidden"
				class="custom-toggle-btn"
				title="Show Sidebar"
				@click="toggleSidebar">
				☰
			</button>

			<!-- upload panel: handles file uploading and parsing, keeps extractedCourses synced with App.vue, hides sidebar when file uploaded to give table more space -->
			<TimetableData
				v-show="activeTab === 'data'"
				:courses="extractedCourses"
				:current-user="loggedInUser"
				@update:courses="handleExtractedCoursesUpdate"
				@go-to-view="handleGoToView"
				@file-uploaded="handleFileUploaded" />

			<!-- calendar view panel: displays activities, handles database sync, persists month/year, redirects to download and upload views -->
			<TimetableView
				v-if="activeTab === 'view'"
				v-model:month="selectedMonth"
				v-model:year="selectedYear"
				:courses="hasPendingImport ? extractedCourses : []"
				:user="loggedInUser"
				@courses-imported="hasPendingImport = false"
				@go-to-download="handleGoToDownload"
				@go-to-upload="handleGoToUpload" />

			<!-- document download panel: generates excel timesheet sheets, pre-filled with selected month/year -->
			<DocumentDownload
				v-if="activeTab === 'download'"
				v-model:month="selectedMonth"
				v-model:year="selectedYear"
				:user="loggedInUser"
				:user-uid="loggedInUserUid"
				@go-to-view="handleGoToView" />
		</NcAppContent>
	</NcContent>
</template>

<style>
/* override nextcloud layout to collapse the sidebar when hidden */
body.dcti-hide-sidebar .app-navigation {
	display: none !important;
	width: 0 !important;
}

/* override nextcloud main content area to take full screen width when sidebar is hidden */
body.dcti-hide-sidebar .app-content {
	margin-inline-start: 0 !important;
	width: 100% !important;
	transition: margin-inline-start 0.3s ease;
}

/* absolute positioned floating toggle button to bring sidebar back on screen */
.custom-toggle-btn {
	position: absolute;
	top: 16px;
	inset-inline-start: 16px;
	z-index: 1000;
	background-color: var(--color-primary-element, #0082c9);
	color: var(--color-primary-element-text, #ffffff);
	padding: 8px 14px;
	border-radius: var(--border-radius-pill, 20px);
	font-weight: bold;
	cursor: pointer;
	box-shadow: 0 2px 6px var(--color-box-shadow, rgba(0, 0, 0, 0.25));
	border: none;
	display: flex;
	align-items: center;
	gap: 6px;
	transition: background-color 0.2s, filter 0.2s;
}

/* hover style for toggle button using Nextcloud primary hover theme color */
.custom-toggle-btn:hover {
	background-color: var(--color-primary-element-hover, #006aa3);
}
</style>
