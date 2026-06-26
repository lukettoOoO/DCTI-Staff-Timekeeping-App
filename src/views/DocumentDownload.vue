<!--
This is the DocumentDownload view. It is used to download generated Excel files with different options selected by the user.
-->
<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import { generateUrl } from '@nextcloud/router';
import DocumentSettings from '../components/DocumentDownload/DocumentSettings.vue' // import the DocumentSettings component, it handles the selection of the user, month, year, academic rank and CRT number
import LeavePeriods from '../components/DocumentDownload/LeavePeriods.vue' // import the LeavePeriods component, it handles the selection of leave periods
import DocumentDownloadHeader from '../components/DocumentDownload/DocumentDownloadHeader.vue' // import the DocumentDownloadHeader component, it handles the header of the page
import DocumentDownloadCards from '../components/DocumentDownload/DocumentDownloadCards.vue' // import the DocumentDownloadCards component, it handles the download cards
import DocumentObservations from '../components/DocumentDownload/DocumentObservations.vue' // import the DocumentObservations component, it handles the observations
import AppFooter from '../components/DocumentDownload/AppFooter.vue' // import the AppFooter component, it handles the footer of the page

// received from `App.vue`
const props = defineProps({
    user: { // currently logged in user
        type: String,
        default: ''
    },
    month: { // the month of the selected date in the calendar view
        type: Number,
        default: () => new Date().getMonth()
    },
    year: { // the year of the selected date in the calendar view
        type: Number,
        default: () => new Date().getFullYear()
    }
})

// emit the `goToView` event to the parent component
// used when the user clicks on the "Back" button in the `DocumentDownloadHeader` component
// navigates to the calendar view
const emit = defineEmits(['goToView'])

// the month of the selected date in the calendar view, received from `App.vue`
const selectedMonth = ref(props.month)
// the year of the selected date in the calendar view, received from `App.vue`
const selectedYear = ref(props.year)

// the username of the user, received from `App.vue`, default to the current logged in user
const documentUserName = ref(props.user)

// the rank options for the user
const rankOptions = [
    { label: 'Assistant Professor (asistent universitar)', value: 'asistent universitar' },
    { label: 'Lecturer (șef de lucrări)', value: 'șef de lucrări' },
    { label: 'Associate Professor (conferențiar universitar)', value: 'conferențiar universitar' },
    { label: 'Professor (profesor universitar)', value: 'profesor universitar' },
    { label: 'Other... (Altul...)', value: 'other' }
]
const selectedRank = ref('asistent universitar') // the default value for the rank is "asistent universitar"
const customRank = ref('') // custom rank if "Other..." is selected
// if "Other..." is selected, the `customRank` will be used, otherwise the `selectedRank` will be used
const finalRank = computed(() => selectedRank.value === 'other' ? customRank.value : selectedRank.value)

const crtNumber = ref('1') // the default value for the CRT number is 1

// watch for changes in the `props.user` (the currently logged in user) and update the `documentUserName` if the user is not set
// `immediate: true` ensures the watch is triggered once immediately when the component is mounted, even if `props.user` hasn't changed yet
watch(() => props.user, (newVal) => {
    if (!documentUserName.value) {
        documentUserName.value = newVal
    }
}, { immediate: true })

// watch for changes in the `props.month` (the month of the selected date in the calendar view) and update the `selectedMonth`
watch(() => props.month, (newVal) => {
    selectedMonth.value = newVal
})

// watch for changes in the `props.year` (the year of the selected date in the calendar view) and update the `selectedYear`
watch(() => props.year, (newVal) => {
    selectedYear.value = newVal
})

const monthNames = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December'
]
// convert month names to options for the month dropdown
const monthOptions = monthNames.map((label, index) => ({ label, value: index }))

// a list of years to choose from, including the current year and 5 years before and after
const yearOptions = computed(() => {
    const currentYearNum = new Date().getFullYear()
    const baseYear = selectedYear.value || currentYearNum
    const years = new Set<number>()

    for (let year = baseYear - 5; year <= baseYear + 5; year++) {
        years.add(year)
    }

    years.add(currentYearNum)
    years.add(selectedYear.value)

    return Array.from(years).sort((left, right) => left - right)
})

// observations in the documents
const observations = ref<string[]>([])

// leave periods in the monthly timesheet document
const leavePeriods = ref([{ start: '', end: '' }])

/**
 * Function to handle annex download, sending the observations as query parameters if they exist.
 * The function generates a URL like: /apps/dctistafftimekeepingapp/download/annex?observations=["obs1","obs2"]
 * The backend (DocumentDataService) can then parse the observations from the query parameters and include them in the generated document.
 * If no observations are provided, the observations query parameter will not be included in the URL.
 */
async function downloadAnnex() {
    // build URL parameters
    const params = new URLSearchParams()
    params.append('month', String(selectedMonth.value + 1))
    params.append('year', String(selectedYear.value))
    params.append('userName', documentUserName.value)
    params.append('academicRank', finalRank.value)
    params.append('crtNumber', crtNumber.value)

    // filter out empty observations
    const validObs = observations.value.filter(obs => obs.trim() !== '')
    if(validObs.length > 0) {
        params.append('observations', JSON.stringify(validObs))
    }

    // build request URL
    const downloadUrl = generateUrl('/apps/dctistafftimekeepingapp/download/annex') + '?' + params.toString()
    // trigger the download by navigating to the generated URL
    window.location.href = downloadUrl
}

/**
 * Function to handle monthly timesheet download, sending the observations and leave periods as query parameters if they exist.
 * The function generates a URL like: /apps/dctistafftimekeepingapp/download/monthly-timesheet?observations=["obs1","obs2"]&leaves=[{"start":"2022-01-01","end":"2022-01-02"}]
 * The backend (DocumentDataService) can then parse the observations and leave periods from the query parameters and include them in the generated document.
 * If no observations or leave periods are provided, the corresponding query parameters will not be included in the URL.
 */
async function downloadMonthlyTimesheet() {
    // build URL parameters
    const params = new URLSearchParams()
    params.append('month', String(selectedMonth.value + 1))
    params.append('year', String(selectedYear.value))
    params.append('userName', documentUserName.value)
    params.append('academicRank', finalRank.value)
    params.append('crtNumber', crtNumber.value)

    // filter out empty leave periods
    const validLeaves = leavePeriods.value.filter(l => l.start !== '' && l.end !== '')
    if(validLeaves.length > 0) {
        params.append('leaves', JSON.stringify(validLeaves))
    }

    // filter out empty observations
    const validObs = observations.value.filter(obs => obs.trim() !== '')
    if(validObs.length > 0) {
        params.append('observations', JSON.stringify(validObs))
    }

    // build request URL
    const downloadUrl = generateUrl('/apps/dctistafftimekeepingapp/download/monthly-timesheet') + '?' + params.toString()
    // trigger the download by navigating to the generated URL
    window.location.href = downloadUrl
}

/**
 * Function to navigate back to the calendar view
 */
function navigateToView() {
    emit("goToView")
}
</script>

<template>
    <div :class="$style.downloadContainer">
        <!-- displays the header and provides the back navigation button -->
        <DocumentDownloadHeader :user="props.user" @navigateBack="navigateToView" />

        <!-- contains the action cards for triggering the downloads -->
        <DocumentDownloadCards 
            @downloadAnnex="downloadAnnex" 
            @downloadMonthlyTimesheet="downloadMonthlyTimesheet" 
        />

        <!-- form where the user edits the profile name, academic rank, month, and year. uses v-model on multiple properties for two-way data binding -->
        <DocumentSettings 
            v-model:documentUserName="documentUserName"
            v-model:selectedRank="selectedRank"
            v-model:customRank="customRank"
            v-model:crtNumber="crtNumber"
            v-model:selectedMonth="selectedMonth"
            v-model:selectedYear="selectedYear"
            :rankOptions="rankOptions"
            :monthOptions="monthOptions"
            :yearOptions="yearOptions"
        />

        <!-- allows adding and editing leave periods -->
        <LeavePeriods 
            v-model:leavePeriods="leavePeriods"
        />

        <!-- allows writing additional observations -->
        <DocumentObservations v-model:observations="observations" />

        <!-- footer of the page -->
        <AppFooter />
    </div>
</template>

<style module>
.downloadContainer {
    padding: 24px;
    max-width: 1400px;
    margin: 0 auto;
}

</style>