export interface Course {
    id?: number | string // unique id
    activity: string // name of activity
    staff: string // name of staff that holds the activity
    location: string // location of activity
    type: string // type of activity (sub-category)
    day: string // day of activity
    start_time: string // start time of activity
    end_time: string // end time of activity
    duration_hours: number // duration of activity
    week_key?: string // key to group activities by week (YYYY-M-W)
    parent_activity_id?: number // id of parent activity
}

/**
 * Calculates the duration in hours of an activity based on the start and end times.
 * @param start The start time of the activity in "HH:MM" format.
 * @param end The end time of the activity in "HH:MM" format.
 * @returns The duration in hours, or 0 if the times are invalid.
 */
export function calculateDuration(start?: string, end?: string): number {
    if (!start || !end) return 0 // validation
    const startHour = parseInt(start.split(':')[0] ?? '0', 10) // gets the hour part of the time string (eg. "09:00" -> 9) using split and parseInt
    const endHour = parseInt(end.split(':')[0] ?? '0', 10) // gets the hour part of the time string (eg. "09:00" -> 9) using split and parseInt
    return Math.max(1, endHour - startHour) // returns the difference between end and start hours, but at least 1
}

/**
 * Formats the time string to "HH" format.
 * @param timeString The time string in "HH:MM" format.
 * @returns The formatted time string in "HH" format.
 */
export function formatHour(timeString?: string): string {
    if (!timeString) return '' // validation
    return timeString.split(':')[0] ?? '' // gets the hour part of the time string (eg. "09:00" -> 9) using split and parseInt
}

/**
 * Removes diacritical marks from a string and converts it to lowercase.
 * @param text The string to normalize.
 * @returns The normalized string.
 */
export function normalizeText(text: string): string {
    return text.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase() // decomposition and then remove diacritics 
}

/**
 * Checks if a staff name matches a full name.
 * @param staffName The name of the staff member. (ex. timetable - prof. Adrian Popescu)
 * @param fullName The full name of the user. (ex. Nextcloud)
 * @returns True if the staff name matches the full name, false otherwise.
 */
export function isMyCourse(staffName: string, fullName: string): boolean {
    if (!staffName || !fullName) return false

    let cleanStaff = staffName.toLowerCase().trim()
    const titles = ['prof', 'conf', 'acad', 'drd', 's.l', 's.i', 'ș.l', 'ș.i', 'c.d', 's l', 's i', 'ș l', 'ș i', 'sl', 'si', 'as', 'dr', 'cd']

    // remove academic titles from name
    let changed = true
    while (changed) {
        changed = false
        for (const t of titles) {
            if (cleanStaff.startsWith(t)) { // if the name starts with an academic title
                const nextChar = cleanStaff[t.length] // the character where the title ends
                if (!nextChar || nextChar === ' ' || nextChar === '.') { // if the next character is a whitespace or a dot
                    cleanStaff = cleanStaff.substring(t.length).trim() // remove the title from the name and trim whitespace
                    while (cleanStaff.startsWith('.')) { // remove dots from the beginning of the name
                        cleanStaff = cleanStaff.substring(1).trim()
                    }
                    changed = true
                    break // exit the loop to restart the process with the cleaned name (a staff member may have multiple titles)
                }
            }
        }
    }

    // normalize
    const normStaff = normalizeText(cleanStaff)
    const normUser = normalizeText(fullName)

    // replace all '.' with ' '
    // split the string by whitespace
    // remove empty strings
    const staffParts = normStaff.replace(/\./g, ' ').split(/\s+/).filter(p => p.length > 0)
    // do the same for the user name
    const userParts = normUser.split(/\s+/).filter(p => p.length > 0)

    if (staffParts.length >= 2) { // if the staff name has at least 2 parts (first name and last name)
        const lastName = staffParts[staffParts.length - 1] // last part is the last name
        const initial = staffParts[0]?.[0] // first character of the first part is the initial
        const hasLastNameMatch = userParts.some(p => p === lastName) // check if user name contains the last name
        const hasInitialMatch = !!initial && userParts.some(p => p[0] === initial) // check if user name contains the initial
        return hasLastNameMatch && hasInitialMatch // return true if both match
    } else {
        return normUser.includes(normStaff) || normStaff.includes(normUser) // fallback to checking if either name contains the other
    }
}
