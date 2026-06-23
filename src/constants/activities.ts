/**
 * This file contains the constants used in the app.
 */

// full names of the months in english
export const monthNames = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December'
]

// shortened names of the months
export const monthShortNames = [
    'jan.', 'feb.', 'mar.', 'apr.', 'may', 'jun.',
    'jul.', 'aug.', 'sep.', 'oct.', 'nov.', 'dec.'
]

// names of the days of the week
export const daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']

// 1-hour time slots to render the rows of the calendar grid
export const timeSlots = [
    '08:00', '09:00', '10:00', '11:00', '12:00', '13:00',
    '14:00', '15:00', '16:00', '17:00', '18:00', '19:00',
    '20:00', '21:00'
]

// available hours used for dropdown selections
export const availableHours = [
    '08:00', '09:00', '10:00', '11:00', '12:00', '13:00',
    '14:00', '15:00', '16:00', '17:00', '18:00', '19:00',
    '20:00', '21:00', '22:00'
]

// activity types mapped to their ui colors
export const activityColors: Record<string, { bg: string, border: string }> = {
    'Curs': { bg: '#0082c922', border: '#0082c9' },
    'Seminar': { bg: '#46ba6122', border: '#46ba61' },
    'Laborator': { bg: '#e2863b22', border: '#e2863b' },
    'Proiect': { bg: '#9b59b622', border: '#9b59b6' },
    'Îndrumare doctoranzi': { bg: '#f1c40f22', border: '#f1c40f' },
    'Consultații': { bg: '#f39c1222', border: '#f39c12' },
    'Evaluare': { bg: '#f1c40f22', border: '#f1c40f' },
    'Pregătire pentru activitatea didactică': { bg: '#f39c1222', border: '#f39c12' },
    'Documentare pentru cercetare': { bg: '#1abc9c22', border: '#1abc9c' },
    'Documentare oportunități de finanțare proiecte': { bg: '#16a08522', border: '#16a085' },
    'Elaborare de cercetare': { bg: '#1abc9c22', border: '#1abc9c' },
    'Proiecte de cercetare': { bg: '#16a08522', border: '#16a085' },
    'Implicare neremunerată în problematica societății': { bg: '#e91e6322', border: '#e91e63' },
    'Gestiune cooperări internaționale': { bg: '#c2185b22', border: '#c2185b' },
    'Alte activități': { bg: '#e91e6322', border: '#e91e63' },
    'cap. A II': { bg: '#f1c40f22', border: '#f1c40f' },
    'cap. B': { bg: '#1abc9c22', border: '#1abc9c' },
    'cap. C': { bg: '#e91e6322', border: '#e91e63' },
    'Deplasare internă': { bg: '#7f8c8d22', border: '#7f8c8d' },
    'Deplasare externă': { bg: '#34495e22', border: '#34495e' },
    'Nu se aplică': { bg: '#55555522', border: '#555555' },
    'Concediu de odihnă': { bg: '#8bc34a22', border: '#8bc34a' },
    'Concediu medical': { bg: '#e9322d22', border: '#e9322d' },
    'Concediu fără salariu': { bg: '#9e9e9e22', border: '#9e9e9e' },
    'Concediu creștere copil': { bg: '#00bcd422', border: '#00bcd4' },
    'Concediu de maternitate': { bg: '#ff980022', border: '#ff9800' },
    'Absențe nemotivate': { bg: '#b71c1c22', border: '#b71c1c' }
}

// activity types grouped into categories for dropdowns
export const activityTypeGroups = [
    {
        label: 'Categoria A I',
        options: ['Curs', 'Seminar', 'Laborator', 'Proiect']
    },
    {
        label: 'Categoria A II',
        options: ['Îndrumare doctoranzi', 'Consultații', 'Evaluare', 'Pregătire pentru activitatea didactică']
    },
    {
        label: 'Categoria B',
        options: ['Documentare pentru cercetare', 'Documentare oportunități de finanțare proiecte', 'Elaborare de cercetare', 'Proiecte de cercetare']
    },
    {
        label: 'Categoria C',
        options: ['Implicare neremunerată în problematica societății', 'Gestiune cooperări internaționale', 'Alte activități']
    },
    {
        label: 'Deplasare',
        options: ['Deplasare internă', 'Deplasare externă']
    },
    {
        label: 'Întreruperi și altele',
        options: ['Nu se aplică', 'Concediu de odihnă', 'Concediu medical', 'Concediu fără salariu', 'Concediu creștere copil', 'Concediu de maternitate', 'Absențe nemotivate']
    }
]

// dictionary mapping full activity names to shortened labels
export const activityTypeLabels: Record<string, string> = {
    'Curs': 'Curs',
    'Seminar': 'Seminar',
    'Laborator': 'Laborator',
    'Proiect': 'Proiect',
    'Îndrumare doctoranzi': 'Îndrumare doctoranzi',
    'Consultații': 'Consultații',
    'Evaluare': 'Evaluare',
    'Pregătire pentru activitatea didactică': 'Pregătire activ. didactică',
    'Documentare pentru cercetare': 'Documentare pentru cercetare',
    'Documentare oportunități de finanțare proiecte': 'Documentare oportunități finanțare',
    'Elaborare de cercetare': 'Elaborare de cercetare',
    'Proiecte de cercetare': 'Proiecte de cercetare',
    'Implicare neremunerată în problematica societății': 'Implicare în problematica societății',
    'Gestiune cooperări internaționale': 'Gestiune cooperări internaționale',
    'Alte activități': 'Alte activități',
    'cap. A II': 'Cap. A II',
    'cap. B': 'Cap. B',
    'cap. C': 'Cap. C',
    'Deplasare internă': 'Deplasare internă',
    'Deplasare externă': 'Deplasare externă',
    'Nu se aplică': 'Nu se aplică',
    'Concediu de odihnă': 'Concediu de odihnă',
    'Concediu medical': 'Concediu medical',
    'Concediu fără salariu': 'Concediu fără salariu',
    'Concediu creștere copil': 'Concediu creștere copil',
    'Concediu de maternitate': 'Concediu de maternitate',
    'Absențe nemotivate': 'Absențe nemotivate',
}

// retrieve the shortened label for a given activity type
export function getActivityTypeLabel(type: string): string {
    return activityTypeLabels[type] ?? type
}
