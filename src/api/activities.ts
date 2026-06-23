/**
 * This is the frontend API layer for the Nextcloud DCTI Staff Timekeeping App. 
 * All frontend API calls go through here. 
 * This file contains functions that make HTTP requests to the Nextcloud API to fetch, save, and delete activities.
 */

import axios from '@nextcloud/axios' // axios is an HTTP client that makes HTTP requests to the server; it is used to send HTTP requests to the Nextcloud API
import { generateUrl } from '@nextcloud/router' // generateUrl is a function that generates the correct URL for the Nextcloud API; it is used to generate the correct URL for the Nextcloud API
import type { Course } from '../utils/activityUtils' // Course is an interface that represents a course; it is used to define the structure of a course object


/**
 * Fetches all activities for the currently logged-in user.
 * @returns {Promise<any>} A promise that resolves to an object containing the array of user activities.
 */
export async function fetchActivities() {
    const response = await axios.get(generateUrl('/apps/dctistafftimekeepingapp/activities')) // sends a GET request to the Nextcloud API to fetch all activities for the logged in user
    return response.data // returns the data from the response (array of activities)
}

/**
 * Saves a single activity (either creates a new one or updates an existing one).
 * @param {any} payload - The data of the activity to save (includes name, time, day, etc.).
 * @returns {Promise<any>} A promise that resolves to an object containing the saved activity data and a success message.
 */
export async function saveActivity(payload: any) {
    const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save'), payload) // sends a POST request to the Nextcloud API to save an activity
    return response.data // returns the data from the response (a single-activity object)
}

/**
 * Saves multiple activities at once. Typically used when importing a list of activities from an Excel file.
 * @param {Course[]} courses - An array of Course objects to be saved.
 * @returns {Promise<any>} A promise that resolves to an object containing the saved activities.
 */
export async function saveActivitiesBulk(courses: Course[]) {
    const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save-bulk'), { courses }) // sends a POST request to the Nextcloud API to save multiple activities
    return response.data // returns the data from the response (array of saved activities)
}

/**
 * Deletes a specific activity based on its ID and the specified scope.
 * @param {number | string} id - The unique identifier of the activity to delete.
 * @param {'current' | 'all'} [scope='current'] - The scope of deletion: 'current' deletes only this instance, 'all' deletes the entire recurring series.
 * @returns {Promise<any>} A promise that resolves to a success confirmation.
 */
export async function deleteActivityRequest(id: number | string, scope: 'current' | 'all' = 'current') {
    const response = await axios.delete(generateUrl(`/apps/dctistafftimekeepingapp/activities/delete?id=${id}&scope=${scope}`))
    return response.data // returns the data from the response (success or failure messages)
}

/**
 * Deletes all activities belonging to the currently logged-in user, effectively resetting their calendar.
 * @returns {Promise<any>} A promise that resolves to a success confirmation.
 */
export async function deleteAllActivitiesRequest() {
    const response = await axios.delete(generateUrl('/apps/dctistafftimekeepingapp/activities/delete-all')) // sends a DELETE request to the Nextcloud API to delete all activities
    return response.data // returns the data from the response (success or failure messages)
}

/**
 * Uploads an Excel file to the server for parsing and extracting timetable data.
 * The file must be packaged inside a FormData object to be transmitted as multipart/form-data.
 * @param {FormData} formData - The form data containing the selected Excel file.
 * @returns {Promise<any>} A promise that resolves to the parsed timetable data extracted from the Excel file.
 */
export async function uploadExcelFile(formData: FormData) {
    const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/upload-excel'), formData, { // sends a POST request to the Nextcloud API to upload an Excel file; headers are set to 'multipart/form-data' to indicate that the request body contains binary data (the Excel file)
        headers: {
            'Content-Type': 'multipart/form-data' // this is required for the backend to correctly parse the uploaded file
        }
    })
    return response.data // returns the data from the response (returns the parsed data from the excel file)
}
