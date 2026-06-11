import { monthShortNames, monthNames, daysOfWeek } from '../constants/activities'

export function addDays(date: Date, days: number): Date {
    const nextDate = new Date(date)
    nextDate.setDate(nextDate.getDate() + days)
    return nextDate
}

export function startOfWeek(date: Date): Date {
    const weekStart = new Date(date)
    const dayIndex = weekStart.getDay()
    const offset = dayIndex === 0 ? -6 : 1 - dayIndex
    weekStart.setDate(weekStart.getDate() + offset)
    weekStart.setHours(0, 0, 0, 0)
    return weekStart
}

export function formatShortDate(date: Date): string {
    return `${date.getDate()} ${monthShortNames[date.getMonth()] ?? ''}`.trim()
}

export function formatLongDate(date: Date): string {
    return `${date.getDate()} ${monthNames[date.getMonth()] ?? ''} ${date.getFullYear()}`.trim()
}

export function getWeeksForMonth(year: number, month: number) {
    const normalizedYear = Number.isFinite(year) ? year : new Date().getFullYear()
    const normalizedMonth = Math.min(11, Math.max(0, month))
    const firstDayOfMonth = new Date(normalizedYear, normalizedMonth, 1)
    const lastDayOfMonth = new Date(normalizedYear, normalizedMonth + 1, 0)
    const weeks = []

    let currentStart = startOfWeek(firstDayOfMonth)
    while (currentStart <= lastDayOfMonth) {
        const currentEnd = addDays(currentStart, 6)
        weeks.push({
            start: currentStart,
            end: currentEnd,
            label: `${formatShortDate(currentStart)} - ${formatShortDate(currentEnd)}`
        })
        currentStart = addDays(currentStart, 7)
    }

    return weeks
}

export function getWeekKey(year: number, month: number, weekIndex: number): string {
    const weeks = getWeeksForMonth(year, month)
    if (weekIndex < 0 || weekIndex >= weeks.length) {
        return ''
    }
    return `${year}-${month + 1}-${weekIndex}`
}

export function isFixedHoliday(date: Date): boolean {
    const month = date.getMonth() + 1
    const day = date.getDate()
    const fixedHolidays = [
        '1-1', '1-2', '1-6', '1-7', '1-24', '5-1', '6-1', 
        '8-15', '11-30', '12-1', '12-25', '12-26'
    ]
    return fixedHolidays.includes(`${month}-${day}`)
}

export function isValidTargetDay(year: number, month: number, weekIndex: number, dayName: string): boolean {
    const weeks = getWeeksForMonth(year, month)
    const week = weeks[weekIndex]
    if (!week) return false
    const dayIndex = daysOfWeek.indexOf(dayName)
    const date = addDays(week.start, dayIndex)
    return date.getMonth() === month && !isFixedHoliday(date)
}

export function weekKeysOverlap(leftWeekKey?: string, rightWeekKey?: string): boolean {
    if (!leftWeekKey || !rightWeekKey) {
        return true
    }
    return leftWeekKey === rightWeekKey
}
