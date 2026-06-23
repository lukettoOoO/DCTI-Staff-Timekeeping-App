<!--- This is the root component of the Vue.js frontent. It acts as a container and a navigation router between 3 main panels and the sidebar.-->
<script setup lang="js">
import NcAppContent from '@nextcloud/vue/components/NcAppContent' // nextcloud Vue layout component for the main app content area wrapper
import NcContent from '@nextcloud/vue/components/NcContent' // nextcloud Vue main container layout for sidebar and content
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation' // nextcloud Vue layout component for left-side navigation sidebar
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem' // nextcloud Vue component for sidebar navigation items
import { ref, onMounted, watch } from 'vue' // vue 3 composition APIs for reactivity, lifecycle, and side-effects

import TimetableData from './TimetableData.vue' // view component for uploading and parsing the Excel timetable
import TimetableView from './TimetableView.vue' // view component displaying the main calendar grid and logged activities
import DocumentDownload from './DocumentDownload.vue' // view component for exporting and downloading generated Excel documents

const activeTab = ref('data') // "data" (default), "view", or "download"
const isSidebarHidden = ref(false) // "false" (default) or "true" (hidden)
const now = new Date()
const selectedMonth = ref(now.getMonth()) // 0 to 11
const selectedYear = ref(now.getFullYear()) // 2024 (default) to ...
const extractedCourses = ref([]) // array of extracted courses from the uploaded Excel timetable
const loggedInUser = ref('') // the logged-in user's display name

/**
 * Reads a number from localStorage.
 * @param key string - key of the value to read from localStorage
 * @param fallback number - fallback value to return if the value is not found in localStorage or if it is not a finite number
 */
function readStoredNumber(key, fallback) {
    const storedValue = Number.parseInt(localStorage.getItem(key) ?? '', 10)
    return Number.isFinite(storedValue) ? storedValue : fallback
}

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
    if (savedTab) {
        activeTab.value = savedTab
    }

    // set month and year
    selectedMonth.value = readStoredNumber('dcti_selected_month', now.getMonth())
    selectedYear.value = readStoredNumber('dcti_selected_year', now.getFullYear())

    // get the logged-in user's display name from Nextcloud's global OC object
    if (window.OC && window.OC.getCurrentUser) {
        const currentUser = window.OC.getCurrentUser()
        if (currentUser && currentUser.displayName) {
            loggedInUser.value = currentUser.displayName
        }
    }
})

/**
 * Hides the sidebar by adding the 'dcti-hide-sidebar' class to the body element and setting the isSidebarHidden reactive variable to true.
 */
function hideSidebar() {
    document.body.classList.add('dcti-hide-sidebar');
    isSidebarHidden.value = true;
}

/**
 * Opens the sidebar by removing the 'dcti-hide-sidebar' class from the body element and setting the isSidebarHidden reactive variable to false.
 */
function openSidebar() {
    document.body.classList.remove('dcti-hide-sidebar');
    isSidebarHidden.value = false;
}

/**
 * Toggles the sidebar by checking the value of the isSidebarHidden reactive variable.
 * If the sidebar is hidden, it opens it by calling openSidebar().
 * If the sidebar is not hidden, it hides it by calling hideSidebar().
 */
function toggleSidebar() {
    if (isSidebarHidden.value) {
        openSidebar();
    } else {
        hideSidebar();
    }
}

/**
 * Positions the calendar on today's date and week.
 */
function resetCalendarToToday() {
    const today = new Date() // creates a copy of the current date
    today.setHours(0, 0, 0, 0) // sets the time to midnight
    const todayTime = today.getTime() // get the time in milliseconds
    
    const year = today.getFullYear() // get the year
    const month = today.getMonth() // get the month
    
    // sets the refs for year and month
    selectedYear.value = year
    selectedMonth.value = month
}

// handlers for custom events emitted by child components to navigate between views
/**
 * Handles the navigation to the view tab.
 * If the data payload contains courses, it updates the extractedCourses ref.
 * If the data payload contains the user's name, it updates the loggedInUser ref.
 * It then resets the calendar to today's date and week, sets the active tab to 'view', and opens the sidebar.
 * @param dataPayload object - optional data payload containing the courses and/or the logged-in user's name
 */
function handleGoToView(dataPayload) {
    if (dataPayload && dataPayload.courses) {
        extractedCourses.value = dataPayload.courses
    }
    if (dataPayload && dataPayload.user) {
        loggedInUser.value = dataPayload.user
    }
    resetCalendarToToday()
    activeTab.value = 'view'
    
    openSidebar()
}

/**
 * Handles the navigation to the download tab.
 * It updates the selected month and year if the data payload contains them, sets the active tab to 'download', and opens the sidebar.
 * @param dataPayload object - optional data payload containing the selected month and/or year
 */
function handleGoToDownload(dataPayload) {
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
function handleGoToUpload() {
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
                @click="activeTab = 'data'"
            >
                <template #icon>
                    <span class="icon-upload"></span>
                </template>
            </NcAppNavigationItem>
            <!-- calendar view navigation item -->
            <NcAppNavigationItem
                id="nav-view"
                name="Timetable view"
                :active="activeTab === 'view'"
                @click="handleGoToView()"
            >
                <template #icon>
                    <span class="icon-calendar-dark"></span>
                </template>
            </NcAppNavigationItem>
            <!-- document download view navigation item -->
            <NcAppNavigationItem
                id="nav-download"
                name="Document download"
                :active="activeTab === 'download'"
                @click="activeTab = 'download'"
            >
                <template #icon>
                    <span class="icon-download"></span>
                </template>
            </NcAppNavigationItem>
        </NcAppNavigation>

        <!-- main app content area -->
         <NcAppContent>
            <!-- custom toggle button to show sidebar when it is hidden -->
            <button v-if="isSidebarHidden" class="custom-toggle-btn" @click="toggleSidebar" title="Show Sidebar">
                ☰
            </button>

            <!-- upload panel: handles file uploading and parsing, navigates to view on success, hides sidebar when file uploaded to give table more space -->
            <TimetableData 
                v-if="activeTab === 'data'"
                @goToView="handleGoToView"
                @fileUploaded="hideSidebar" 
            />
            
            <!-- calendar view panel: displays activities, handles database sync, redirects to download and upload views -->
            <TimetableView 
                v-if="activeTab === 'view'" 
                :courses="extractedCourses"
                :user="loggedInUser"
                @coursesImported="extractedCourses = []"
                @goToDownload="handleGoToDownload"
                @goToUpload="handleGoToUpload"
            />
            
            <!-- document download panel: generates excel timesheet sheets, pre-filled with selected month/year -->
            <DocumentDownload 
                v-if="activeTab === 'download'"
                :user="loggedInUser"
                :month="selectedMonth"
                :year="selectedYear"
                @goToView="handleGoToView"
            />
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
    margin-left: 0 !important;
    width: 100% !important;
    transition: margin-left 0.3s ease;
}

/* absolute positioned floating toggle button to bring sidebar back on screen */
.custom-toggle-btn {
    position: absolute;
    top: 16px;
    left: 16px;
    z-index: 1000;
    background-color: var(--color-primary, #0f1010);
    color: white;
    padding: 8px 14px;
    border-radius: var(--border-radius-pill, 20px);
    font-weight: bold;
    cursor: pointer;
    box-shadow: 0 2px 6px rgba(0,0,0,0.3);
    border: none;
    display: flex;
    align-items: center;
    gap: 6px;
    transition: background-color 0.2s;
}

/* hover style for toggle button using primary dark theme color */
.custom-toggle-btn:hover {
    background-color: var(--color-primary-dark, #006096);
}
</style>