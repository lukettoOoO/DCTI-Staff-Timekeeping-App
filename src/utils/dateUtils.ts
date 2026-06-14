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
        let validStart = currentStart < firstDayOfMonth ? firstDayOfMonth : currentStart
        let validEnd = currentEnd > lastDayOfMonth ? lastDayOfMonth : currentEnd

        weeks.push({
            start: currentStart,
            end: currentEnd,
            label: `${formatShortDate(validStart)} - ${formatShortDate(validEnd)}`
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

function getOrthodoxEasterDate(year: number): Date {
    const a = year % 19;
    const b = year % 4;
    const c = year % 7;
    const d = (19 * a + 15) % 30;
    const e = (2 * b + 4 * c + 6 * d + 6) % 7;
    const f = d + e;
    
    const month = (f <= 9) ? 2 : 3;
    const day = (f <= 9) ? (22 + f) : (f - 9);
    
    const julianDate = new Date(year, month, day);
    julianDate.setDate(julianDate.getDate() + 13);
    return julianDate;
}

function getCatholicEasterDate(year: number): Date {
    const a = year % 19;
    const b = Math.floor(year / 100);
    const c = year % 100;
    const d = Math.floor(b / 4);
    const e = b % 4;
    const f = Math.floor((b + 8) / 25);
    const g = Math.floor((b - f + 1) / 3);
    const h = (19 * a + b - d - g + 15) % 30;
    const i = Math.floor(c / 4);
    const k = c % 4;
    const L = (32 + 2 * e + 2 * i - h - k) % 7;
    const m = Math.floor((a + 11 * h + 22 * L) / 451);
    
    const month = Math.floor((h + L - 7 * m + 114) / 31) - 1;
    const day = ((h + L - 7 * m + 114) % 31) + 1;
    
    return new Date(year, month, day);
}

export function isHoliday(date: Date): boolean {
    const month = date.getMonth() + 1
    const day = date.getDate()
    const fixedHolidays = [
        '1-1', '1-2', '1-6', '1-7', '1-24', '5-1', '6-1', 
        '8-15', '11-30', '12-1', '12-25', '12-26'
    ]
    if (fixedHolidays.includes(`${month}-${day}`)) {
        return true;
    }

    const year = date.getFullYear();
    const targetTimestamp = new Date(year, date.getMonth(), date.getDate()).getTime();
    
    const checkEasterHolidays = (easterDate: Date) => {
        const offsets = [-2, 0, 1, 49, 50];
        for (const offset of offsets) {
            const hDate = new Date(easterDate);
            hDate.setDate(hDate.getDate() + offset);
            hDate.setHours(0, 0, 0, 0);
            if (hDate.getTime() === targetTimestamp) return true;
        }
        return false;
    };

    if (checkEasterHolidays(getOrthodoxEasterDate(year))) return true;
    if (checkEasterHolidays(getCatholicEasterDate(year))) return true;

    return false;
}

export function isValidTargetDay(year: number, month: number, weekIndex: number, dayName: string): boolean {
    const weeks = getWeeksForMonth(year, month)
    const week = weeks[weekIndex]
    if (!week) return false
    const dayIndex = daysOfWeek.indexOf(dayName)
    const date = addDays(week.start, dayIndex)
    return date.getMonth() === month && !isHoliday(date)
}

export function weekKeysOverlap(leftWeekKey?: string, rightWeekKey?: string): boolean {
    if (!leftWeekKey || !rightWeekKey) {
        return true
    }
    return leftWeekKey === rightWeekKey
}
