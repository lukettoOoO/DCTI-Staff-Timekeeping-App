import { loadState } from '@nextcloud/initial-state'
import { daysOfWeek } from '../constants/activities'
import { addDays, getWeekKey, getWeeksForMonth, isHoliday } from './dateUtils'

export interface Course {
	id?: number | string // unique id
	activity: string // name of activity
	staff: string // name of staff that holds the activity
	original_staff?: string // preserves original parsed staff name when claimed/unclaimed in UI
	location: string // location of activity
	type: string // type of activity (sub-category)
	day: string // day of activity
	start_time: string // start time of activity
	end_time: string // end time of activity
	duration_hours: number // duration of activity
	week_key?: string // key to group activities by week (YYYY-M-W)
	parent_activity_id?: number // id of parent activity
	claimed?: boolean // explicit ownership flag for extracted courses
	edit_scope?: 'current' | 'all' // target edit scope
}

export interface PeriodHoursSummary {
	weekWorkedHours: number
	weekNormedHours: number
	monthWorkedHours: number
	monthNormedHours: number
}

const UUID_REGEX = /^\{?[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\}?$/i

const DELEGATION_TYPES = new Set(['Deplasare internă', 'Deplasare externă'])

const NON_WORKING_TYPES = new Set([
	'Nu se aplică',
	'Concediu de odihnă',
	'Concediu medical',
	'Concediu fără salariu',
	'Concediu creștere copil',
	'Concediu de maternitate',
	'Absențe nemotivate',
])

/**
 * Checks whether a value matches a 36-character UUID/GUID string (such as Active Directory objectGUID).
 * @param value - Candidate string to test.
 * @return True if value is a UUID string, false otherwise.
 */
export function isUuid(value?: string | null): boolean {
	if (!value) return false
	return UUID_REGEX.test(value.trim())
}

/**
 * Sanitizes a user display name by removing control characters and suppressing raw AD/LDAP UUIDs.
 * @param name - Raw display name candidate.
 * @param uid - Optional authenticated Nextcloud UID (to detect LDAP fallback where displayName equals uid).
 * @return A readable display name or empty string when unavailable or UUID-like.
 */
export function sanitizeDisplayName(name?: string | null, uid?: string | null): string {
	if (!name) return ''
	// eslint-disable-next-line no-control-regex
	const clean = name.replace(/[\u0000-\u001F\u007F]/g, '').trim()
	if (!clean || isUuid(clean)) {
		return ''
	}
	if (uid && isUuid(uid) && clean.toLowerCase() === uid.trim().toLowerCase()) {
		return ''
	}
	return clean
}

/**
 * Loads the current authenticated user's UID and sanitized displayName from Nextcloud initial state
 * (provided by PageController::index() via IInitialStateService).
 * @return Object containing uid and sanitized displayName.
 */
export function loadCurrentUserIdentity(): { uid: string, displayName: string } {
	try {
		const state = loadState<{ uid?: string, displayName?: string }>(
			'dctistafftimekeepingapp',
			'currentUser',
			{ uid: '', displayName: '' },
		)
		const uid = typeof state?.uid === 'string' ? state.uid.trim() : ''
		const displayName = sanitizeDisplayName(state?.displayName, uid)
		return { uid, displayName }
	} catch {
		return { uid: '', displayName: '' }
	}
}

/**
 * Calculates the duration in hours of an activity based on the start and end times.
 * @param start - The start time of the activity in "HH:MM" format.
 * @param end - The end time of the activity in "HH:MM" format.
 * @return The duration in hours, or 0 if the times are invalid.
 */
export function calculateDuration(start?: string, end?: string): number {
	if (!start || !end) return 0 // validation
	const startHour = parseInt(start.split(':')[0] ?? '0', 10) // gets the hour part of the time string (eg. "09:00" -> 9) using split and parseInt
	const endHour = parseInt(end.split(':')[0] ?? '0', 10) // gets the hour part of the time string (eg. "09:00" -> 9) using split and parseInt
	return Math.max(1, endHour - startHour) // returns the difference between end and start hours, but at least 1
}

/**
 * Formats the time string to "HH" format.
 * @param timeString - The time string in "HH:MM" format.
 * @return The formatted time string in "HH" format.
 */
export function formatHour(timeString?: string): string {
	if (!timeString) return '' // validation
	return timeString.split(':')[0] ?? '' // gets the hour part of the time string (eg. "09:00" -> 9) using split and parseInt
}

/**
 * Removes diacritical marks from a string and converts it to lowercase.
 * @param text - The string to normalize.
 * @return The normalized string.
 */
export function normalizeText(text: string): string {
	return text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase() // decomposition and then remove diacritics
}

/**
 * Normalizes and tokenizes a personal/staff name after stripping leading academic titles.
 * @param rawName - Raw name string from timetable or AD displayName.
 * @return Array of normalized name tokens (including single-letter initials).
 */
function tokenizePersonName(rawName: string): string[] {
	let clean = normalizeText(rawName).trim()
	const titles = [
		's.l', 's.i', 'c.d', 's l', 's i',
		'prof', 'conf', 'acad', 'asist', 'lect',
		'drd', 'ing', 'dr', 'sl', 'si', 'as', 'cd',
		'mat', 'fiz', 'ec', 'arh',
	]

	// remove academic titles from name
	let changed = true
	while (changed) {
		changed = false
		for (const title of titles) {
			if (clean.startsWith(title)) { // if the name starts with an academic title
				const nextChar = clean[title.length] // the character where the title ends
				if (!nextChar || nextChar === ' ' || nextChar === '.' || nextChar === ',' || nextChar === '-') { // if the next character is whitespace or punctuation
					clean = clean.substring(title.length).trim() // remove the title from the name and trim whitespace
					while (clean.startsWith('.') || clean.startsWith(',') || clean.startsWith('-')) { // remove punctuation from the beginning of the name
						clean = clean.substring(1).trim()
					}
					changed = true // a title was removed, there may be more titles to remove, so we need to check again
					break // exit the loop to restart the process with the cleaned name (a staff member may have multiple titles)
				}
			}
		}
	}

	return clean
		.split(/[\s.,-]+/)
		.map(token => token.trim())
		.filter(token => token.length > 0)
}

/**
 * Checks whether every initial token matches the first letter of a distinct full token
 * outside already-consumed indices, optionally falling back to exact 1-character tokens
 * present in the user's profile (e.g. middle initials like "Ion A. Popescu").
 * @param initialTokens - Single-character alphabetic initial tokens.
 * @param targetFullTokens - Full name tokens (length >= 2) from the user profile.
 * @param usedIndices - Indices in targetFullTokens already matched by full tokens.
 * @param targetSingleTokens - Optional single-character alphabetic tokens from the user profile.
 * @param usedSingleIndices - Optional indices in targetSingleTokens already consumed.
 * @return True if all initials match distinct target tokens.
 */
function matchInitialTokensDistinct(
	initialTokens: string[],
	targetFullTokens: string[],
	usedIndices: Set<number>,
	targetSingleTokens: string[] = [],
	usedSingleIndices: Set<number> = new Set<number>(),
): boolean {
	for (const initial of initialTokens) {
		const matchedFullIdx = targetFullTokens.findIndex(
			(token, idx) => !usedIndices.has(idx) && token[0] === initial,
		)
		if (matchedFullIdx !== -1) {
			usedIndices.add(matchedFullIdx)
			continue
		}

		const matchedSingleIdx = targetSingleTokens.findIndex(
			(token, idx) => !usedSingleIndices.has(idx) && token === initial,
		)
		if (matchedSingleIdx !== -1) {
			usedSingleIndices.add(matchedSingleIdx)
			continue
		}

		return false
	}
	return true
}

/**
 * Checks if a timetable staff name matches the authenticated user's full display name.
 * Supports exact normalized matches, numeric/single-character AD tokens ("test user 1", "Ion A. Popescu"),
 * titles (including ing./asist./lect.), inverted "Popescu I." formats, hyphenated AD names ("Luca-Adrian Mihuț"),
 * and prevents collisions between colleagues sharing the same surname and first-name initial when full given names differ.
 * @param staffName - The name of the staff member in the timetable (ex. "Prof. dr. ing. Popescu I.").
 * @param fullName - The display name of the user (ex. "Ion Popescu").
 * @return True if the staff name matches the user's name, false otherwise.
 */
export function isMyCourse(staffName: string, fullName: string): boolean {
	if (!staffName || !fullName || isUuid(staffName) || isUuid(fullName)) {
		return false
	}

	const trimmedStaff = staffName.trim().toLowerCase()
	const trimmedFull = fullName.trim().toLowerCase()
	if (trimmedStaff === '' || trimmedStaff === 'unknown' || trimmedFull === '' || trimmedFull === 'unknown') {
		return false
	}

	const normalizedStaff = normalizeText(staffName).replace(/\s+/g, ' ').trim()
	const normalizedFull = normalizeText(fullName).replace(/\s+/g, ' ').trim()
	if (normalizedStaff !== '' && normalizedStaff === normalizedFull) {
		return true
	}

	const staffTokens = tokenizePersonName(staffName)
	const userTokens = tokenizePersonName(fullName)

	const fullStaffTokens = staffTokens.filter(t => t.length >= 2)
	const singleStaffTokens = staffTokens.filter(t => t.length === 1)
	const fullUserTokens = userTokens.filter(t => t.length >= 2)
	const singleUserTokens = userTokens.filter(t => t.length === 1)

	if (fullStaffTokens.length === 0 || fullUserTokens.length === 0) {
		return false
	}

	// Verify non-alphabetic 1-character tokens (e.g. digit "1" in "test user 1") exist identically in userTokens
	const usedSingleUserIndices = new Set<number>()
	const alphabeticInitialTokens: string[] = []
	for (const token of singleStaffTokens) {
		if (!/^[a-z]$/.test(token)) {
			const exactIdx = singleUserTokens.findIndex(
				(ut, idx) => !usedSingleUserIndices.has(idx) && ut === token,
			)
			if (exactIdx === -1) {
				return false
			}
			usedSingleUserIndices.add(exactIdx)
		} else {
			alphabeticInitialTokens.push(token)
		}
	}

	// Case 1: Timetable includes 2+ full name words (e.g. "Adrian Popa", "Luca-Adrian Mihuț", "Prof. test user 1")
	// Require full-word token matching so "Adrian Popa" never collides with "Andrei Popa"
	if (fullStaffTokens.length >= 2) {
		const allStaffInUser = fullStaffTokens.every(token => fullUserTokens.includes(token))
		const allUserInStaff = fullUserTokens.length >= 2 && fullUserTokens.every(token => fullStaffTokens.includes(token))

		if (!allStaffInUser && !allUserInStaff) {
			return false
		}

		if (alphabeticInitialTokens.length === 0) {
			return true
		}

		const usedIndices = new Set<number>()
		fullUserTokens.forEach((token, idx) => {
			if (fullStaffTokens.includes(token)) {
				usedIndices.add(idx)
			}
		})
		return matchInitialTokensDistinct(
			alphabeticInitialTokens,
			fullUserTokens,
			usedIndices,
			singleUserTokens,
			new Set<number>(usedSingleUserIndices),
		)
	}

	// Case 2: Surname + initial(s)/single-char token(s) such as "Popescu I.", "I. Popescu", "Mihuț L.A.", or "Popescu I. A."
	if (singleStaffTokens.length >= 1) {
		const singleSurname = fullStaffTokens[0]!
		if (alphabeticInitialTokens.length === 0) {
			return fullUserTokens.length === 1 && fullUserTokens[0] === singleSurname
		}

		const surnameIndices: number[] = []
		fullUserTokens.forEach((token, idx) => {
			if (token === singleSurname) {
				surnameIndices.push(idx)
			}
		})

		for (const surnameIdx of surnameIndices) {
			const usedIndices = new Set<number>([surnameIdx])
			const allowSingleFallback = fullUserTokens.length === 1
			// First try matching alphabetic initials strictly against fullUserTokens;
			// allow fallback to singleUserTokens (middle initials) only if at least one full given name also matched (or user profile only has 1 full token).
			if (matchInitialTokensDistinct(alphabeticInitialTokens, fullUserTokens, new Set<number>(usedIndices))) {
				return true
			}
			const probeUsedFull = new Set<number>([surnameIdx])
			const probeUsedSingle = new Set<number>(usedSingleUserIndices)
			if (
				matchInitialTokensDistinct(alphabeticInitialTokens, fullUserTokens, probeUsedFull, singleUserTokens, probeUsedSingle)
				&& (allowSingleFallback || probeUsedFull.size > 1)
			) {
				return true
			}
		}
		return false
	}

	// Case 3: Single word without initials -> match only if user profile is that exact single token
	return fullUserTokens.length === 1 && fullUserTokens[0] === fullStaffTokens[0]
}

/**
 * Computes worked hours and normed hours (Mon-Fri excluding public holidays)
 * for both the selected week and the entire selected month.
 * @param courses - All saved user activities.
 * @param year - Selected calendar year.
 * @param month - Selected calendar month (0-11).
 * @param selectedWeekIndex - 0-based selected week index within the month.
 * @param includeCatholicEaster - Whether Catholic Easter/Pentecost count as public holidays.
 * @return Summary object containing week and month worked & normed hours.
 */
export function computePeriodHoursSummary(
	courses: Course[],
	year: number,
	month: number,
	selectedWeekIndex: number,
	includeCatholicEaster: boolean = false,
): PeriodHoursSummary {
	const weeks = getWeeksForMonth(year, month)
	let weekWorkedHours = 0
	let weekNormedHours = 0
	let monthWorkedHours = 0
	let monthNormedHours = 0

	for (let w = 0; w < weeks.length; w++) {
		const week = weeks[w]
		if (!week) continue

		const validWeekDays = new Set<string>()
		let workingDaysInWeek = 0

		for (let d = 0; d < 7; d++) {
			const date = addDays(week.start, d)
			const inCurrentMonth = date.getMonth() === month
			const holiday = isHoliday(date, includeCatholicEaster)
			if (inCurrentMonth && !holiday) {
				const dayName = daysOfWeek[d]
				if (dayName) {
					validWeekDays.add(dayName)
				}
				if (d < 5) {
					workingDaysInWeek++
				}
			}
		}

		const normedForWeek = workingDaysInWeek * 8
		monthNormedHours += normedForWeek
		if (w === selectedWeekIndex) {
			weekNormedHours = normedForWeek
		}

		const weekKey = getWeekKey(year, month, w)
		const weekCourses = courses.filter(c => c.week_key === weekKey)

		// detect delegation precedence days first (each delegation day = 8h, overrides other day entries)
		const delegationDaysInWeek = new Set<string>()
		for (const course of weekCourses) {
			if (validWeekDays.has(course.day) && DELEGATION_TYPES.has(course.type)) {
				delegationDaysInWeek.add(course.day)
			}
		}

		let workedInWeek = delegationDaysInWeek.size * 8

		for (const course of weekCourses) {
			if (!validWeekDays.has(course.day) || delegationDaysInWeek.has(course.day)) {
				continue
			}

			if (NON_WORKING_TYPES.has(course.type)) {
				continue
			}

			const hours = Number(course.duration_hours) > 0
				? Number(course.duration_hours)
				: calculateDuration(course.start_time, course.end_time)

			workedInWeek += hours
		}

		monthWorkedHours += workedInWeek
		if (w === selectedWeekIndex) {
			weekWorkedHours = workedInWeek
		}
	}

	return {
		weekWorkedHours,
		weekNormedHours,
		monthWorkedHours,
		monthNormedHours,
	}
}
