<script setup lang="js">
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import { ref } from 'vue'

import TimetableData from './TimetableData.vue'
import TimetableView from './TimetableView.vue'

const activeTab = ref('data')

const extractedCourses = ref([]) // store the extracted courses data to pass to the view component
const loggedInUser = ref('')

function handleGoToView(dataPayload) {
    console.log("Received payload:", dataPayload)
    if (dataPayload && dataPayload.courses) {
        extractedCourses.value = dataPayload.courses
    }
    if (dataPayload && dataPayload.user) {
        loggedInUser.value = dataPayload.user
    }
    activeTab.value = 'view'
}

</script>

<template>
    <NcContent app-name="dctistafftimekeepingapp">
        <!-- Nextcloud interface sidebar-->
        <NcAppNavigation>
            <NcAppNavigationItem
                id="nav-data"
                name="Timetable file upload"
                :active="activeTab === 'data'"
                @click="activeTab = 'data'"
            >
                <template #icon>
                    <span class="icon-file"></span>
                </template>
            </NcAppNavigationItem>
            <NcAppNavigationItem
                id="nav-view"
                name="Timetable view"
                :active="activeTab === 'view'"
                @click="activeTab = 'view'"
            >
                <template #icon>
                    <span class="icon-calendar-dark"></span>
                </template>
            </NcAppNavigationItem>
        </NcAppNavigation>

        <!-- show selected component-->
         <NcAppContent>
            <TimetableData 
                v-if="activeTab === 'data'"
                @goToView="handleGoToView"
            />
            <TimetableView 
                v-if="activeTab === 'view'" 
                :courses="extractedCourses"
                :user="loggedInUser"
            />
         </NcAppContent>
    </NcContent>
</template>