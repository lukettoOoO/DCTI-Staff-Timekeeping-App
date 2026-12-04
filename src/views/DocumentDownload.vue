<!--
This is the DocumentDownload view. It is used to download generated Excel files with different options selected by the user.
-->
<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { sanitizeDisplayName } from '../utils/activityUtils' // ensures AD/LDAP UUIDs never populate document name inputs
import { getWorkingDaysCount } from '../utils/dateUtils' // validates leave intervals client-side before requesting export
import { showErrorToast, showSuccessToast, showWarningToast } from '../utils/toastUtils' // native Nextcloud toast feedback
import DocumentSettings from '../components/DocumentDownload/DocumentSettings.vue' // import the DocumentSettings component, it handles the selection of the user, month, year, academic rank, CRT number, and optional Catholic holidays
import LeavePeriods from '../components/DocumentDownload/LeavePeriods.vue' // import the LeavePeriods component, it handles the selection of leave periods
import DocumentDownloadHeader from '../components/DocumentDownload/DocumentDownloadHeader.vue' // import the DocumentDownloadHeader component, it handles the header of the page
import DocumentDownloadCards from '../components/DocumentDownload/DocumentDownloadCards.vue' // import the DocumentDownloadCards component, it handles the download cards
import DocumentObservations from '../components/DocumentDownload/DocumentObservations.vue' // import the DocumentObservations component, it handles the observations
import AppFooter from '../components/DocumentDownload/AppFooter.vue' // import the AppFooter component, it handles the footer of the page

interface PersistedDocumentSettings {
	documentUserName?: string
	selectedRank?: string
	customRank?: string
	crtNumber?: string
	includeCatholicEaster?: boolean
}

// received from `App.vue`
const props = defineProps({
	user: { // currently logged in user's sanitized display name
		type: String,
		default: '',
	},
	userUid: { // internal Nextcloud/AD UID used solely to key persisted preferences in localStorage
		type: String,
		default: '',
	},
	month: { // the month of the selected date in the calendar view
		type: Number,
		default: () => new Date().getMonth(),
	},
	year: { // the year of the selected date in the calendar view
		type: Number,
		default: () => new Date().getFullYear(),
	},
})

// emit `goToView` when clicking "Back" and keep month/year synchronized with `App.vue`
const emit = defineEmits(['goToView', 'update:month', 'update:year'])

const MIN_YEAR = 2000 // minimum supported export year matching backend validation
const MAX_YEAR = 2100 // maximum supported export year matching backend validation

/**
 * Clamps a year value into the supported [MIN_YEAR, MAX_YEAR] range (2000..2100).
 * @param year - Candidate year value.
 * @return Clamped integer year within [2000, 2100].
 */
function clampYear(year: number): number {
	return Math.min(MAX_YEAR, Math.max(MIN_YEAR, year))
}

// the month of the selected date in the calendar view, received from `App.vue`
const selectedMonth = ref(props.month)
// the year of the selected date in the calendar view, received from `App.vue` and clamped to [2000, 2100]
const selectedYear = ref(clampYear(props.year))

// the display name printed on the document, received from `App.vue` and safeguarded against AD UUIDs
const documentUserName = ref(sanitizeDisplayName(props.user, props.userUid))

// the rank options for the user
const rankOptions = [
	{ label: 'Assistant Professor (asistent universitar)', value: 'asistent universitar' },
	{ label: 'Lecturer (șef de lucrări)', value: 'șef de lucrări' },
	{ label: 'Associate Professor (conferențiar universitar)', value: 'conferențiar universitar' },
	{ label: 'Professor (profesor universitar)', value: 'profesor universitar' },
	{ label: 'Other... (Altul...)', value: 'other' },
]
const selectedRank = ref('asistent universitar') // the default value for the rank is "asistent universitar"
const customRank = ref('') // custom rank if "Other..." is selected
// if "Other..." is selected, the `customRank` will be used, otherwise the `selectedRank` will be used
const finalRank = computed(() => selectedRank.value === 'other' ? customRank.value : selectedRank.value)

const crtNumber = ref('1') // the default value for the CRT number is 1
const includeCatholicEaster = ref(false) // optional Catholic Easter/Pentecost statutory holidays flag (disabled by default)

// observations in the documents
const observations = ref<string[]>([])

// leave periods in the monthly timesheet document (populates `Concedii Cd` on `Zile_libere+CO`)
const leavePeriods = ref<Array<{ start: string, end: string }>>([{ start: '', end: '' }])

// loading states for async Excel downloads so buttons disable cleanly while generating workbooks
const isDownloadingAnnex = ref(false)
const isDownloadingMonthly = ref(false)

const monthNames = [
	'January', 'February', 'March', 'April', 'May', 'June',
	'July', 'August', 'September', 'October', 'November', 'December',
]
// convert month names to options for the month dropdown
const monthOptions = monthNames.map((label, index) => ({ label, value: index }))

// a list of years to choose from, including the current year and 5 years before and after, clamped to [2000, 2100]
const yearOptions = computed(() => {
	const currentYearNum = clampYear(new Date().getFullYear())
	const baseYear = clampYear(selectedYear.value || currentYearNum)
	const years = new Set<number>()
	const startYear = Math.max(MIN_YEAR, baseYear - 5)
	const endYear = Math.min(MAX_YEAR, baseYear + 5)

	for (let year = startYear; year <= endYear; year++) {
		years.add(year)
	}

	years.add(currentYearNum)
	years.add(baseYear)

	return Array.from(years).sort((left, right) => left - right)
})

// per-user localStorage key scoped by Nextcloud UID so shared workstations keep preferences isolated
const settingsStorageKey = computed(() => {
	const uidPart = props.userUid?.trim() || 'default'
	return `dcti_doc_settings_${uidPart}`
})

/**
 * Loads persisted document settings from localStorage for the active UID, rejecting any UUID values.
 */
function loadPersistedSettings(): void {
	try {
		const raw = localStorage.getItem(settingsStorageKey.value)
		if (!raw) {
			return
		}
		const parsed = JSON.parse(raw) as PersistedDocumentSettings
		const safeStoredName = sanitizeDisplayName(parsed.documentUserName, props.userUid)
		if (safeStoredName !== '') {
			documentUserName.value = safeStoredName
		}
		if (typeof parsed.selectedRank === 'string' && parsed.selectedRank !== '') {
			selectedRank.value = parsed.selectedRank
		}
		if (typeof parsed.customRank === 'string') {
			customRank.value = parsed.customRank
		}
		if (typeof parsed.crtNumber === 'string' && parsed.crtNumber !== '') {
			crtNumber.value = parsed.crtNumber
		}
		if (typeof parsed.includeCatholicEaster === 'boolean') {
			includeCatholicEaster.value = parsed.includeCatholicEaster
		}
	} catch {
		// ignore malformed localStorage entries
	}
}

/**
 * Persists user-specific document preferences (name, rank, CRT number, Catholic holiday toggle) to localStorage.
 */
function savePersistedSettings(): void {
	try {
		const payload: PersistedDocumentSettings = {
			documentUserName: sanitizeDisplayName(documentUserName.value, props.userUid),
			selectedRank: selectedRank.value,
			customRank: customRank.value,
			crtNumber: crtNumber.value,
			includeCatholicEaster: includeCatholicEaster.value,
		}
		localStorage.setItem(settingsStorageKey.value, JSON.stringify(payload))
	} catch {
		// ignore localStorage quota errors
	}
}

onMounted(() => {
	loadPersistedSettings()
})

// reload settings if userUid resolves or changes
watch(() => props.userUid, () => {
	loadPersistedSettings()
})

// watch for changes in `props.user` (the currently logged in user) and fill `documentUserName` if blank
// `immediate: true` ensures the watch is triggered once immediately when the component is mounted, even if `props.user` hasn't changed yet
watch(() => props.user, (newVal) => {
	const safe = sanitizeDisplayName(newVal, props.userUid)
	if (!documentUserName.value && safe) {
		documentUserName.value = safe
	}
}, { immediate: true })

// watch for changes in `props.month` (the month of the selected date in the calendar view) and update `selectedMonth`
watch(() => props.month, (newVal) => {
	if (newVal !== selectedMonth.value) {
		selectedMonth.value = newVal
	}
})

// watch for changes in `props.year` (the year of the selected date in the calendar view) and update `selectedYear`
watch(() => props.year, (newVal) => {
	const clampedYear = clampYear(newVal)
	if (clampedYear !== selectedYear.value) {
		selectedYear.value = clampedYear
	}
})

// propagate local month/year edits back to `App.vue`
watch(selectedMonth, (newVal) => {
	emit('update:month', newVal)
})

watch(selectedYear, (newVal) => {
	emit('update:year', newVal)
})

// automatically persist user preferences whenever form values change
watch([documentUserName, selectedRank, customRank, crtNumber, includeCatholicEaster], () => {
	savePersistedSettings()
})

/**
 * Extracts a clean download filename from a Content-Disposition HTTP header, falling back when absent.
 * @param headerValue - Raw Content-Disposition header value.
 * @param fallback - Default filename used when the header does not include one.
 * @return Resolved filename string.
 */
function extractFilenameFromHeader(headerValue: unknown, fallback: string): string {
	if (typeof headerValue !== 'string' || headerValue === '') {
		return fallback
	}
	const utf8Match = /filename\*=UTF-8''([^;\s]+)/i.exec(headerValue)
	if (utf8Match && utf8Match[1]) {
		try {
			return decodeURIComponent(utf8Match[1])
		} catch {
			return fallback
		}
	}
	const quotedMatch = /filename="?([^";]+)"?/i.exec(headerValue)
	if (quotedMatch && quotedMatch[1]) {
		return quotedMatch[1].trim()
	}
	return fallback
}

/**
 * Decodes an error message from an Axios error whose responseType was set to `'blob'`.
 * @param error - Unknown caught error value.
 * @return Human-readable error message.
 */
async function parseBlobErrorMessage(error: unknown): Promise<string> {
	const errObj = error as { response?: { data?: unknown }, message?: string }
	const data = errObj.response?.data

	if (data instanceof Blob) {
		try {
			const text = (await data.text()).trim()
			if (text.startsWith('{')) {
				const parsed = JSON.parse(text) as { error?: string, message?: string }
				if (parsed.error) return parsed.error
				if (parsed.message) return parsed.message
			}
			if (text !== '') {
				return text
			}
		} catch {
			// fall back to generic Axios error message
		}
	}

	return errObj.message || 'Server error while generating the Excel document.'
}

/**
 * Downloads a generated Excel workbook via Axios blob request so loading indicators and server errors
 * appear inline via Nextcloud toasts instead of navigating the browser tab on failure.
 * @param url - Endpoint URL with query parameters.
 * @param fallbackFilename - Fallback .xlsx filename when Content-Disposition is missing.
 * @param kind - Document type ('annex' or 'monthly') controlling the corresponding card loading state.
 */
async function downloadDocumentBlob(url: string, fallbackFilename: string, kind: 'annex' | 'monthly'): Promise<void> {
	const loadingRef = kind === 'annex' ? isDownloadingAnnex : isDownloadingMonthly
	if (loadingRef.value) {
		return
	}

	loadingRef.value = true
	try {
		const response = await axios.get(url, { responseType: 'blob' })
		const contentType = String(response.headers['content-type'] ?? '').toLowerCase()
		const blob = response.data as Blob

		// reject unexpected plain-text or JSON error payloads returned inside a 200 blob response
		if (contentType.includes('text/plain') || contentType.includes('application/json')) {
			const errorText = await blob.text()
			throw new Error(errorText || 'Failed to generate Excel workbook.')
		}

		// trigger native file save using a temporary object URL
		const filename = extractFilenameFromHeader(response.headers['content-disposition'], fallbackFilename)
		const blobUrl = URL.createObjectURL(blob)
		const anchor = document.createElement('a')
		anchor.href = blobUrl
		anchor.download = filename
		document.body.appendChild(anchor)
		anchor.click()
		anchor.remove()
		setTimeout(() => URL.revokeObjectURL(blobUrl), 1000)

		showSuccessToast(`Downloaded ${filename}`)
	} catch (error) {
		const msg = await parseBlobErrorMessage(error)
		console.error('Excel download failed:', msg)
		showErrorToast(`Could not download document: ${msg}`)
	} finally {
		loadingRef.value = false
	}
}

/**
 * Function to handle annex download, sending settings, observations, and optional `catholicEaster` as query parameters.
 * Uses an async Axios blob request rather than a raw page redirect so errors show clean toast notifications.
 */
async function downloadAnnex(): Promise<void> {
	// build URL parameters with sanitized staff name
	const safeDocName = sanitizeDisplayName(documentUserName.value, props.userUid)
	const params = new URLSearchParams()
	params.append('month', String(selectedMonth.value + 1))
	params.append('year', String(selectedYear.value))
	params.append('userName', safeDocName)
	params.append('academicRank', finalRank.value)
	params.append('crtNumber', crtNumber.value)
	if (includeCatholicEaster.value) {
		params.append('catholicEaster', '1')
	}

	// filter out empty observations
	const validObs = observations.value.filter(obs => obs.trim() !== '')
	if (validObs.length > 0) {
		params.append('observations', JSON.stringify(validObs))
	}

	// build request URL and trigger async blob download
	const downloadUrl = generateUrl('/apps/dctistafftimekeepingapp/download/annex') + '?' + params.toString()
	const fallbackFile = `Anexa_Pontaj_${selectedMonth.value + 1}_${selectedYear.value}.xlsx`
	await downloadDocumentBlob(downloadUrl, fallbackFile, 'annex')
}

/**
 * Function to handle monthly timesheet download after validating leave period ranges,
 * sending settings, leave periods, observations, and optional `catholicEaster` as query parameters.
 */
async function downloadMonthlyTimesheet(): Promise<void> {
	// validate leave periods live before issuing the download request
	for (const leave of leavePeriods.value) {
		const hasStart = leave.start.trim() !== ''
		const hasEnd = leave.end.trim() !== ''
		if (hasStart !== hasEnd) {
			showWarningToast('Please enter both a start date and an end date for each leave period (or remove incomplete rows).')
			return
		}
		if (hasStart && hasEnd && getWorkingDaysCount(leave.start, leave.end, includeCatholicEaster.value) === null) {
			showWarningToast('Invalid leave period: end date must be on or after start date.')
			return
		}
	}

	// build URL parameters with sanitized staff name
	const safeDocName = sanitizeDisplayName(documentUserName.value, props.userUid)
	const params = new URLSearchParams()
	params.append('month', String(selectedMonth.value + 1))
	params.append('year', String(selectedYear.value))
	params.append('userName', safeDocName)
	params.append('academicRank', finalRank.value)
	params.append('crtNumber', crtNumber.value)
	if (includeCatholicEaster.value) {
		params.append('catholicEaster', '1')
	}

	// filter out empty leave periods
	const validLeaves = leavePeriods.value.filter(l => l.start !== '' && l.end !== '')
	if (validLeaves.length > 0) {
		params.append('leaves', JSON.stringify(validLeaves))
	}

	// filter out empty observations
	const validObs = observations.value.filter(obs => obs.trim() !== '')
	if (validObs.length > 0) {
		params.append('observations', JSON.stringify(validObs))
	}

	// build request URL and trigger async blob download
	const downloadUrl = generateUrl('/apps/dctistafftimekeepingapp/download/monthly-timesheet') + '?' + params.toString()
	const fallbackFile = `Pontaj_${selectedMonth.value + 1}_${selectedYear.value}.xlsx`
	await downloadDocumentBlob(downloadUrl, fallbackFile, 'monthly')
}

/**
 * Function to navigate back to the calendar view.
 */
function navigateToView(): void {
	emit('goToView')
}
</script>

<template>
	<div :class="$style.downloadContainer">
		<!-- displays the header and provides the back navigation button -->
		<DocumentDownloadHeader :user="props.user" @navigate-back="navigateToView" />

		<!-- contains the action cards for triggering the downloads -->
		<DocumentDownloadCards
			:is-downloading-annex="isDownloadingAnnex"
			:is-downloading-monthly="isDownloadingMonthly"
			@download-annex="downloadAnnex"
			@download-monthly-timesheet="downloadMonthlyTimesheet" />

		<!-- form where the user edits the profile name, academic rank, month, year, and optional Catholic holidays. uses v-model on multiple properties for two-way data binding -->
		<DocumentSettings
			v-model:document-user-name="documentUserName"
			v-model:selected-rank="selectedRank"
			v-model:custom-rank="customRank"
			v-model:crt-number="crtNumber"
			v-model:selected-month="selectedMonth"
			v-model:selected-year="selectedYear"
			v-model:include-catholic-easter="includeCatholicEaster"
			:rank-options="rankOptions"
			:month-options="monthOptions"
			:year-options="yearOptions" />

		<!-- allows adding and editing leave periods (populates Concedii Cd in Zile_libere+CO) -->
		<LeavePeriods
			v-model:leave-periods="leavePeriods"
			:include-catholic-easter="includeCatholicEaster" />

		<!-- allows writing additional observations -->
		<DocumentObservations v-model:observations="observations" />

		<!-- footer of the page -->
		<AppFooter />
	</div>
</template>

<style module>
/* wrapper container for the document download page */
.downloadContainer {
	padding: 24px;
	max-width: 1400px;
	margin: 0 auto;
}
</style>
