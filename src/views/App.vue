<script setup lang="js">
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import { ref, onMounted, watch } from 'vue'
import { getWeeksForMonth } from '../utils/dateUtils'

import TimetableData from './TimetableData.vue'
import TimetableView from './TimetableView.vue'
import DocumentDownload from './DocumentDownload.vue'

const activeTab = ref('data')
const isSidebarHidden = ref(false)
const now = new Date()
const selectedMonth = ref(now.getMonth())
const selectedYear = ref(now.getFullYear())
const selectedWeekIndex = ref(0)

function readStoredNumber(key, fallback) {
    const storedValue = Number.parseInt(localStorage.getItem(key) ?? '', 10)
    return Number.isFinite(storedValue) ? storedValue : fallback
}

// persist active tab in localStorage so that it remains consistent across page reloads
watch(activeTab, (newTab) => {
    localStorage.setItem('dcti_active_tab', newTab)
})

watch(selectedMonth, (newMonth) => {
    localStorage.setItem('dcti_selected_month', String(newMonth))
})

watch(selectedYear, (newYear) => {
    localStorage.setItem('dcti_selected_year', String(newYear))
})

watch(selectedWeekIndex, (newWeekIndex) => {
    localStorage.setItem('dcti_selected_week_index', String(newWeekIndex))
})

const extractedCourses = ref([]) 
const loggedInUser = ref('')

// on component mount, check if there's a saved active tab in localStorage and set it
onMounted(() => {
    const savedTab = localStorage.getItem('dcti_active_tab')
    if (savedTab) {
        activeTab.value = savedTab
    }

    selectedMonth.value = readStoredNumber('dcti_selected_month', now.getMonth())
    selectedYear.value = readStoredNumber('dcti_selected_year', now.getFullYear())
    selectedWeekIndex.value = Math.max(0, readStoredNumber('dcti_selected_week_index', 0))

    // get the logged-in user's display name from Nextcloud's global OC object
    if (window.OC && window.OC.getCurrentUser) {
        const currentUser = window.OC.getCurrentUser()
        if (currentUser && currentUser.displayName) {
            loggedInUser.value = currentUser.displayName
        }
    }
})

// functions to handle sidebar visibility
function hideSidebar() {
    document.body.classList.add('dcti-hide-sidebar');
    isSidebarHidden.value = true;
}

function openSidebar() {
    document.body.classList.remove('dcti-hide-sidebar');
    isSidebarHidden.value = false;
}

function toggleSidebar() {
    if (isSidebarHidden.value) {
        openSidebar();
    } else {
        hideSidebar();
    }
}

function resetCalendarToToday() {
    const today = new Date()
    today.setHours(0, 0, 0, 0)
    const todayTime = today.getTime()
    
    const year = today.getFullYear()
    const month = today.getMonth()
    
    selectedYear.value = year
    selectedMonth.value = month
    
    const weeks = getWeeksForMonth(year, month)
    let wIndex = 0
    for (let i = 0; i < weeks.length; i++) {
        const start = weeks[i].start.getTime()
        const end = weeks[i].end.getTime()
        if (todayTime >= start && todayTime <= end) {
            wIndex = i
            break
        }
    }
    selectedWeekIndex.value = wIndex
}

// handlers for custom events emitted by child components to navigate between views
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

function handleGoToDownload(dataPayload) {
    if (dataPayload) {
        if (dataPayload.month !== undefined) selectedMonth.value = dataPayload.month
        if (dataPayload.year !== undefined) selectedYear.value = dataPayload.year
    }
    activeTab.value = 'download'
    openSidebar()
}

function handleGoToUpload() {
    activeTab.value = 'data'
    openSidebar()
}

</script>

<template>
    <!-- app content using custom Nextcloud components -->
    <NcContent app-name="dctistafftimekeepingapp">
        <!-- navigation sidebar -->
        <NcAppNavigation v-show="!isSidebarHidden">
            <NcAppNavigationItem
                id="nav-data"
                name="Timetable file upload"
                :active="activeTab === 'data'"
                @click="activeTab = 'data'"
                @goToUpload="activeTab = 'data'"
            >
                <template #icon>
                    <span class="icon-upload"></span>
                </template>
            </NcAppNavigationItem>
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

        <!-- app content -->
         <NcAppContent>
            <button v-if="isSidebarHidden" class="custom-toggle-btn" @click="toggleSidebar" title="Show Sidebar">
                ☰
            </button>

            <TimetableData 
                v-if="activeTab === 'data'"
                @goToView="handleGoToView"
                @fileUploaded="hideSidebar" 
            />
            
            <TimetableView 
                v-if="activeTab === 'view'" 
                :courses="extractedCourses"
                :user="loggedInUser"
                :selected-month="selectedMonth"
                :selected-year="selectedYear"
                :selected-week-index="selectedWeekIndex"
                @update:selectedMonth="selectedMonth = $event"
                @update:selectedYear="selectedYear = $event"
                @update:selectedWeekIndex="selectedWeekIndex = $event"
                @coursesImported="extractedCourses = []"
                @goToDownload="handleGoToDownload"
                @goToUpload="handleGoToUpload"
            />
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
body.dcti-hide-sidebar .app-navigation {
    display: none !important;
    width: 0 !important;
}

body.dcti-hide-sidebar .app-content {
    margin-left: 0 !important;
    width: 100% !important;
    transition: margin-left 0.3s ease;
}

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

.custom-toggle-btn:hover {
    background-color: var(--color-primary-dark, #006096);
}
</style>