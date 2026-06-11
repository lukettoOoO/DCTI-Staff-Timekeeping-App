export interface Course {
    id?: number | string
    activity: string
    staff: string
    location: string
    type: string
    day: string
    start_time: string
    end_time: string
    duration_hours: number
    week_key?: string
    parent_activity_id?: number
}

export function sameEditedActivity(left: Course, right: Course): boolean {
    if (left.parent_activity_id !== undefined && left.parent_activity_id !== null) {
        return left.parent_activity_id === right.parent_activity_id
    }

    return left.activity === right.activity
        && left.type === right.type
        && left.location === right.location
        && left.staff === right.staff
        && left.day === right.day
        && left.start_time === right.start_time
        && left.end_time === right.end_time
        && left.duration_hours === right.duration_hours
}

export function calculateDuration(start?: string, end?: string): number {
    if (!start || !end) return 0
    const startHour = parseInt(start.split(':')[0] ?? '0', 10)
    const endHour = parseInt(end.split(':')[0] ?? '0', 10)
    return Math.max(0, endHour - startHour)
}

export function formatHour(timeString?: string): string {
    if(!timeString) return ''
    return timeString.split(':')[0] ?? ''
}

export function normalizeText(text: string): string {
    return text.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase()
}

export function isMyCourse(staffName: string, fullName: string): boolean {
    if(!staffName || !fullName) return false

    let cleanStaff = staffName.toLowerCase().trim()
    const titles = ['prof', 'conf', 'acad', 'drd', 's.l', 's.i', 'ș.l', 'ș.i', 'c.d', 's l', 's i', 'ș l', 'ș i', 'sl', 'si', 'as', 'dr', 'cd']
    
    let changed = true
    while(changed) {
        changed = false
        for (const t of titles) {
            if (cleanStaff.startsWith(t)) {
                const nextChar = cleanStaff[t.length]
                if (!nextChar || nextChar === ' ' || nextChar === '.') {
                    cleanStaff = cleanStaff.substring(t.length).trim()
                    while (cleanStaff.startsWith('.')) {
                        cleanStaff = cleanStaff.substring(1).trim()
                    }
                    changed = true
                    break
                }
            }
        }
    }

    const normStaff = normalizeText(cleanStaff)
    const normUser = normalizeText(fullName)

    const staffParts = normStaff.replace(/\./g, ' ').split(/\s+/).filter(p => p.length > 0)
    const userParts = normUser.split(/\s+/).filter(p => p.length > 0)

    if(staffParts.length >= 2) {
        const lastName = staffParts[staffParts.length - 1]
        const initial = staffParts[0]?.[0]
        const hasLastNameMatch = userParts.some(p => p === lastName)
        const hasInitialMatch = !!initial && userParts.some(p => p[0] === initial)
        return hasLastNameMatch && hasInitialMatch
    }
    return normUser.includes(normStaff) || normStaff.includes(normUser)
}
