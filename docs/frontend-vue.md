# Frontend (Vue.js)

## Prerequisites

The frontend application is built using **Vue 3** and **TypeScript**, integrating seamlessly into the Nextcloud ecosystem. N

**Prerequisites:**
- Development requires **Node.js** and **npm** (at the current LTS versions, usually declared in the `package.json` file under the `engines` field, for example Node 24 and npm 11).
- It is recommended to use **nvm** (Node Version Manager) to quickly install and switch between the correct Node.js versions using simple commands like `nvm install` or `nvm use`.

**Build Scripts:**
Because code written in Vue, TypeScript, and SCSS cannot be executed directly by the browser, it must be compiled:
- `npm install` - Installs all necessary dependencies.
- `npm run dev` - Compiles the application for the development environment.
- `npm run watch` - Compiles the application and stays active, automatically recompiling every time you save a file (extremely useful during development).
- `npm run build` - Compiles and minifies (compresses) the code for production, optimizing it for end users.
- `npm run sass` / `npm run sass:watch` - Used strictly for compiling style sheets (SCSS to CSS).

**Rule for commits:** The compiled code (generated for production) *must* be included in the commit! Before pushing changes to the server (`git push`), make sure you have run the production build (e.g., `make build-js-production` or `npm run build`) and committed the resulting files.

(Official Nextcloud docs: https://docs.nextcloud.com/server/latest/developer_manual/server/code-front-end.html)

## Frontend Structure (`src/`)

All the source code responsible for the user interface is organized in the `src/` folder. This architecture clearly separates visual logic from server communication:

```bash
src/
├── api/          # network logic; functions that make HTTP requests to the backend
├── components/   # reusable UI components (modals, specific buttons, forms, etc.) (used by the views)
├── composables/  # application logic and state management; where the downloaded data is kept in memory and reusable functions
├── constants/    # global variables and values (e.g., colors, standard IDs, predefined lists)
├── utils/        # helper functions (e.g., date parsing, time calculations)
├── views/        # main pages/screens of the application (e.g., TimetableView, TimetableData, DocumentDownload)
└── main.ts       # entry point; instantiate Vue and "attach" it to the base Nextcloud page
```

## Overview

The following diagram illustrates the high-level architecture of the Vue frontend and its interaction with the Nextcloud backend:

```mermaid
graph TD
    subgraph Frontend [Vue.js Frontend]
        direction TB
        M[main.ts<br/>Entry Point] -->|Mounts| A[App.vue<br/>Root Component & Navigation]
        
        subgraph Views [Main Views]
            direction LR
            A -->|activeTab='data'| TD[TimetableData.vue<br/>File Upload]
            A -->|activeTab='view'| TV[TimetableView.vue<br/>Calendar/Timetable]
            A -->|activeTab='download'| DD[DocumentDownload.vue<br/>PDF/Excel Exports]
        end

        subgraph Core [Logic & Utilities]
            C[composables/<br/>State Management]
            U[utils/<br/>Date & Time Helpers]
        end
        
        subgraph Network [API Layer]
            API[api/<br/>Axios / HTTP Requests]
        end

        Views -.-> C
        Views -.-> U
        Views --> API
    end

    subgraph Backend [Backend]
        BC[ActivityController]
    end

    API <-->|JSON over HTTP| BC
```

## Composables, Constants and Utils

### [src/api/activities.ts](../src/api/activities.ts)

- This file contains the API request functions that handle the communication between the frontend and the backend (controllers). All functions use the `@nextcloud/axios` library to make HTTP requests to the Nextcloud server. `@nextcloud/axios` is a customized wrapper around axios which adds extra functionality for Nextcloud applications. It automatically handles the CSRF token validation which would otherwise be required for POST/PUT/DELETE requests, so the developer does not have to bother themselves with security matters. *Axios* is used to automatically make HTTP requests to the backend controllers and also to handle and process JSON responses.
- The `generateUrl` function from `@nextcloud/router` is used to generate the correct URL for the Nextcloud API. It receives a relative URL and automatically adds the base URL of the Nextcloud instance, including the app ID. For example, `generateUrl('/activities')` would return `'/index.php/apps/my-app/activities'`.
- Each function in this file makes a HTTP request and uses `async` which basically permits code in the function to run asyncronously, meaning that the lines which contain the `await` keyword won't stop the entire frontend code execution and will be frozen, until they receive a response. *An async function declaration creates an AsyncFunction object. Each time when an async function is called, it returns a new Promise which will be resolved with the value returned by the async function, or rejected with an exception uncaught within the async function. Async functions can contain zero or more await expressions. Await expressions make promise-returning functions behave as though they are synchronous by suspending execution until the returned promise is fulfilled or rejected. The resolved value of the promise is treated as the return value of the await expression. Use of async and await enables the use of ordinary try / catch blocks around asynchronous code* (https://developer.mozilla.org/en-US/docs/Web/JavaScript/Reference/Statements/async_function). Each function header also contains the `export` keyword, which means that the function can be imported and used in other files.
```
GET — Retrieves data without side effects.
POST — Submits data to create a new resource.
DELETE — Removes the specified resource.
```
(https://api7.ai/learning-center/api-101/http-methods-in-apis)

Each function in this file has the following structure:
```typescript
export async function functionName(arguments) {
    const response = await axios.method(generateUrl('/relative/url'), arguments);
    return response.data;
}

// an overview of the functions in this file:
fetchActivities() // GET request to the Nextcloud API to fetch all activities for the logged in user
saveActivity(payload: any) // POST request to the Nextcloud API to save a single activity,
saveActivitiesBulk(courses: Course[]) // POST request to the Nextcloud API to save multiple activities
deleteActivityRequest(id: number | string, scope: 'current' | 'all' = 'current') // DELETE request to the Nextcloud API to delete an activity
deleteAllActivitiesRequest() // DELETE request to the Nextcloud API to delete all activities
uploadExcelFile(formData: FormData) // POST request to the Nextcloud API to upload an Excel file
```
- Each function returns a response, which contains the data from the axios response. `fetchActivites()`, `saveActivity()`, `saveActivitiesBulk()` returns an array of activities or the saved/modified activities, while `deleteActivityRequest()`, `deleteAllActivitiesRequest()` return a success/failure message and `uploadExcelFile()` returns the parsed activities from the uploaded excel file.
- The `uploadExcelFile()` function uses a `FormData` object because standard `JSON` payloads cannot efficiently handle binary data like an Excel `.xlsx` file. By using `FormData` along with the `multipart/form-data` header, the physical file is correctly packaged and sent to the server as a native file upload which can be found by the PHP backend using something like `$uploadedFile = $this->request->getUploadedFile('file');` (Nextcloud handles the `$_FILES` superglobal array automatically using the `IRequest` wrapper library).

### [src/composables/useCalendarState.ts](../src/composables/useCalendarState.ts)
`ref` (reference) is used in Vue to create a reactive variable. Each time the value of a ref changes, the component will re-render to reflect the change. This is useful for keeping the UI in sync with the state of the application.
`computed` is used in Vue to create a computed property. A computed property is a property that is computed from other reactive variables. `computed` will keep the result of its operations cached until one of its reactive dependencies changes, at which point it will re-compute the cached value.

This function is used to handle the calendar state for the app, keeping the calendar on track with the current selected month and week.

`currentMonth` is a ref to the current month.
`currentYear` is a ref to the current year.
`currentWeekIndex` is a ref to the current week index.
`weekOptions` is a computed property that returns an array of week objects for the current month (a month in a year can have 4, 5, 6 weeks, depending on the month and year - this is adapted to the timekeeping document week/month logic).
`safeSelectedWeekIndex` makes sure that the current week index is always within the range of the week options.
`selectedWeek` is a computed property that returns the week object for the current week index (if there is a week object available, otherwise it returns null)
`calendarDays` is a computed property that dynamically generates an array of the 7 days for the currently selected week. For each day, it calculates the exact date, formats it, and determines if it belongs to the currently viewed month (isCurrentMonth) and if it is a weekend or public holiday (isHoliday). Finally, it flags the day as isValid (meaning hours can be logged) strictly if it is both in the current month and not a holiday. To compute this property, several utility functions from [src/utils/dateUtils.ts](../src/utils/dateUtils.ts) are used. A week object has the following structure:
```typescript
{
    key: dayName,
    name: dayName,
    dateLabel: formatShortDate(date),
    fullDateLabel: formatLongDate(date),
    isCurrentMonth: isCurrent,
    isHoliday: holiday,
    isValid: isCurrent && !holiday
}
```
`validDaysForCurrentWeek` is a computed property that filters out of `calendarDays` only the valid days of the week (the ones that are in the current month and not a holiday) using the `isValid` property from `calendarDays`.
`monthOptions` (computed proprety) are the months of the year mapped to an index.
`yearOptions` (computed property) are the years to display in the year dropdown and are calculated using the `currentYear` ref and `Date` methods. It returns an array of 5 years (the current year and 2 before and 2 after). The years are stored in ascending order.
`handleMonthChange`, `handleYearChange`, `handleWeekChange` are functions that respond to the event of selecting different month, year or week values from the dropdowns of the calendar. They handle these events by getting the target element of the event `onst target = event.target as HTMLSelectElement | null` and calculating the new values for `currentMonth`, `currentYear` and `currentWeekIndex` by parsing the value of the target of the event as a `Number` so it can be used as an index. Vue uses `@change` as an event listener in its `<template>` section where the event handler function is specified and the event data is passed as argument to this function.
`watch` works almost in the same way as `computed`, but while `computed` only calculates the new value if it is requested, `watch` calculates the new value no matter if it is needed or not any time its variable changes. `watch` receives as argument the variable it watches and a function to execute when that variable changes; the function receives as argument the new value of the watched variable.
- The final return block exposes the reactive state variables, computed properties, and event handler functions so that the importing Vue component can access them and bind them to the HTML template.

### [src/constants/activities.ts](../src/constants/activities.ts)
- This file stores all the fixed values that are used in the frontend code throughout the application.
- `monthNames` `monthShortNames` `daysOfWeek` are arrays that store the names of the months and days of the week. They are used for rendering the table header of the calendar and labels in the UI. `timeSlots` is used to define until which hour the calendar grid is being rendered (how many rows it has) and `availableHours` is used to define the time intervals that activities can take place in. Each activity sub-category in the calendar has a specific color and border color which is defined in the `activityColors` object. For example, `Curs` has a background color of `#0082c922` and a border color of `#0082c9`. Because each category in the annex has a sub-category in the monthly timekeeping sheet, `activityTypeGroups` maps each sub-category to its parent category.
Example:
```typescript
const activityTypeGroups = [
    {
        label: 'Categoria A I',
        options: ['Curs', 'Seminar', 'Laborator', 'Proiect']
    },
    ... // and so on
];
```
- Because some activities have a longer name, `activityTypeLabels` maps each activity to a shorter name. Example: `"Documentare oportunități de finanțare proiecte": "Documentare oportunități finanțare"`. This is done by using a `Record<string, string>` which is an object that maps keys of type `string` to values of type `string`. The `getActivityTypeLabel(type: string)` returns the shorter activity type name if it exists.

### [src/utils/dateUtils.ts](../src/utils/dateUtils.ts)
- This includes all the utility functions of the app related to date calculations for the calendar and other functionalities. It contains multiple helper functions that handle date calculations. Most of these functions use methods from `Date`.
- `addDays(date: Date, days: number)` simply adds a specified number of days to a given date. 
- `startOfWeek(date: Date)` calculates the Monday of the the week that the date given as argument to the function is; it does this by calculating an offset based on the day index of the week (0-6, where 0 is Sunday), i.e. if the given date is a Monday, the offset will be 0, if it is a Tuesday, the offset will be -1, and so on (it uses the formula `offset = dayIndex === 0 ? -6 : 1 - dayIndex`); the date of the Monday is obtained by subtracting the offset from the given date.
- `formatShortDate(date: Date)` formats a date in `dd Mmm` format and `formatLongDate(date: Date)` formats a date in `dd Mmm yyyy` format.
- `getWeeksForMonth(year: number, month: number)` returns the weeks for a specific month and year in the form of an array. This is important for the dropdown menu in the calendar from which the user selects the desired week in the selected month. The function first validates the data and calculates `firstDayOfMonth` and `lastDayOfMonth`. It uses `startOfWeek(date: Date)` to calculate the first Monday of the week that the date of `firstDayOfMonth` is in and starts a loop which runs as long as the `currentStart` date is less than or equal to the `lastDayOfMonth` date. In each iteration of the loop, it calculates the end of the current week by adding 6 days to the `currentStart` date. Then, it adjusts the `validStart` and `validEnd` dates to be within the range of the current month (so that only days in the current month are considered for the weeks). Finally, it pushes the week object into the `weeks` array and updates the `currentStart` date to the `currentEnd` date + 1 day to move to the next week. Each week object has the following structure:
```ts
{
    start: currentStart, // start of the current week
    end: currentEnd, // end of the current week
    label: `${formatShortDate(validStart)} - ${formatShortDate(validEnd)}` // label for the current week
}
```
- To have a universal identification for each week in a month, which is used by `useCalendarState.ts` but also by the database for example (`week_key`), the week key is computed using the `getWeekKey(year: number, month: number, weekIndex: number)` function, which returns the week key for a given year, month, and week index. It uses `getWeeksForMonth(year: number, month: number)` described above to get all the weeks in the given month, it validates the data, and then it returns the week key for the given week index. The week key is computed using the formula `year-month-weekIndex`.
- `getOrthodoxEasterDate(year: number)` calculates the exact date of Orthodox Easter for a given year using Gauss's Easter algorithm. It first computes the date according to the Julian calendar using modulo arithmetic based on the lunar cycle and the solar year. Because the Orthodox Church still uses the Julian calendar for this calculation, the function finally adds 13 days to convert the result into the modern Gregorian calendar date, returning a `Date` object. More info here: https://en.wikipedia.org/wiki/Date_of_Easter#Gauss'_Easter_algorithm
- `getCatholicEasterDate(year: number)` calculates the exact date of Catholic Easter for a given year using the Computus algorithm (also known as the Meeus/Jones/Butcher algorithm) which computes the date directly for the Gregorian calendar. More info here: https://en.wikipedia.org/wiki/Date_of_Easter#Anonymous_Gregorian_algorithm
- Using `isHoliday(date: Date)`, the frontend can check if a date is a holiday or not. This function creates an array of hardcoded known holiday dates that occur every year, in conformity with the legislation in Romania and it first checks if the given date is part of this array. It then uses the `checkEasterHolidays` function to calculate if the given date is part of the Easter holidays. This function also uses the offsets `[-2, 0, 1, 49, 50]` to identify the holiday dates related to the Easter holiday (`-2` for Good Friday, `0` for Easter Sunday, `1` for Easter Monday, `49` for Pentecost Sunday, `50` for Pentecost Monday). It adds these offsets to the Easter date given as parameter and checks if the given date of its parent function (`isHoliday`) matches any of the computed Easter-related holiday dates (it also uses timestamps for more accuracy). The function returns `true` if the date is a holiday, and `false` otherwise. 
- The `isValidTargetDay(year: number, month: number, weekIndex: number, dayName: string)` function is used by the calendar to mark days that are not valid for timekeeping in the current month. A day is valid for timekeeping only if it is part of the current month and is not a holiday. It obtains the weeks in the current month using the `getWeeksForMonth()` function and cheks if the week given as parameter is part of the current month. It also checks if the day name given as parametet is valid for timekeeping by looking up its index in `daysOfWeek` and addint that number to the Monday (`week.start`) of the current week. Finally, it validates that this newly computed date strictly belongs to the currently selected month and is not a public holiday. It returns `true` if the day is valid, `false` otherwise.

### [src/utils/activityUtils.ts](../src/utils/activityUtils.ts)
- This file contains all the helper functions that involve activity data manipulation. It also includes the `Course` interface that defines the structure of an activity in terms of the frontend:
```ts
interface Course {
    id?: number | string // unique id
    activity: string // name of activity
    staff: string // name of staff that holds the activity
    location: string // location of activity
    type: string // type of activity (sub-category)
    day: string // day of activity
    start_time: string // start time of activity
    end_time: string // end time of activity
    duration_hours: number // duration of activity
    week_key?: string // key to group activities by week (e.g. "YYYY-M-W") - this is the same week key that has been discussed above
    parent_activity_id?: number // id of parent activity
}
```
- Two activities are the same if they have the same `parent_activity_id`. For example, if an activity is part of a recurring series (they all have the same `parent_activity_id`), then if one activity of the recurring series is edited and "All weeks" is selected, then all the activities under the same series will suffer the change. But if "Current week only" is selected and the activity is edited, then only that specific activity will be edited and it will be completely decoupled from the recurring series, by having its `parent_activity_id` set to `null` (making it a standalone activity).
- The `calculateDuration(start?: string, end?: string)` is used to calculate the `duration_hourse` of an activity based on its start and end times expected as parameters in the format `HH:MM`. It validates the data end then it extracts the hours from `start` and `end` parametere (ex. `start.split(':')[0] ?? '0', 10`). Then it calculates the difference between them and it guarantees that returns at least the value `1` in case of failure.
- `formatHour(timeString?: string)` is used to get the hour part of a string (`HH`), expecting a string in `HH:MM` format: `timeString.split(':')[0]`.
- Because many activity/staff names use diacritical marks, `normalizeText(text: string)` is used to remove them and convert the text to lowercase. It decomposes the special unicode characters in the string using `normalize("NFD")` and replaces the extra parts from them (ex. the comma from ș) with an empty string using `replace(/[\u0300-\u036f]/g, "")` (regular expression) and converts the string `toLowerCase()`.
- `isMyCourse(staffName: string, fullName: string)` is one of the most important frontend functions of the app because the app is projected to handle only the personal activities of each staff member extracted from the timetable. Discrepancies between the name that exists in the timetable and the name associated with the Nextcloud account may appear. So, the app starts by formatting the `staffName` to lowercase and eliminating whitespaces: `cleanStaff`. Then it proceeds with eliminating the academic titles from the `cleanStaff` with string parsing and functions. A staff member may have multiple titles and that is also handled here. Then both `cleanStaff` and `fullName` are normalized into `normStaff` and `normUser`, respectively. Then these names are formatted and split by spaces in separate words (`staffParts` and `userParts`). After that, the last name is extracted from `staffParts` and the initial of the first name is also extracted from `staffParts` and checks if the last name matches with any element of `userParts` and also if the initial of the first name matches with any element of `userParts`. If both match, it returns true, otherwise false. There is also a fallback mechanism here for checking if the user name is part of the staff name (in case the staff name is just a single word like "Luca").

### [src/utils/toastUtils.ts](../src/utils/toastUtils.ts)
- This file contains the utility function to show temporary toast messages in the app.
- `showToast(message: string)` is a utility function which creates a dynamic HTML element of type `div` (with CSS styles) directly through DOM manipulation. It is styled by using CSS transitions (`toast.style.transition = "opacity 0.3s ease";`) and `setTimeout()` to remove the toast from the DOM after 3 seconds with a fade-out animation.

### [src/main.ts](../src/main.ts)
- This is the entry point of the frontend Vue.js application. It is used to initialize the Vue app and mount it to the DOM. It is the first executed code by the frontend when the page is loaded. It uses the `createApp` Vue function to initialize a new instance of the Vue application, and the `mount` function to attach the app to a DOM element with the ID `#dctistafftimekeepingapp` (this ID is defined in `templates/index.php`).

## Views and Components

## [src/views/App.vue](../src/App.vue)
- This is the main component of the frontend Vue.js application. It is the root component of the application and contains the main layout and navigation structure. It acts as a container and a navigation router between 3 main panels and the sidebar.
Each Vue file has the following structure:
```html
<script setup lang="ts">
// This is where the logic part of the component is defined
...
</script>

<template>
  <!-- This is where the template/HTML structure of the component is defined -->
  ...
</template>

<style scoped>
/* This is where the CSS styles for the component are defined */
...
</style>
```

- The frontend Vue application uses Nextcloud Vue components for UI. These components are imported in the **`<script>`** section from the `@nextcloud/vue` package and are used to create a consistent UI across the application. These Nextcloud components are used for full Nextcloud integration and for the components of the app to respect the Nextcloud design and UI guidelines. The Nextcloud components are used for the application layout, sidebar, tables, buttons, dropdowns, etc..
```javascript
import NcAppContent from '@nextcloud/vue/components/NcAppContent' // nextcloud Vue layout component for the main app content area wrapper
import NcContent from '@nextcloud/vue/components/NcContent' // nextcloud Vue main container layout for sidebar and content
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation' // nextcloud Vue layout component for left-side navigation sidebar
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem' // nextcloud Vue component for sidebar navigation items

import TimetableData from './TimetableData.vue' // view component for uploading and parsing the Excel timetable
import TimetableView from './TimetableView.vue' // view component displaying the main calendar grid and logged activities
import DocumentDownload from './DocumentDownload.vue' // view component for exporting and downloading generated Excel documents
```
The app uses reactive (`ref()`) variables to handle what's shown on the screen:
- `activeTab` holds the current value for the active tab from the sidebar: `'data'` (default), `'view'` or `'download'`; 
- `isSidebarHidden` holds the current value for the visibility of the sidebar: `true` (hidden) or `false` (shown);
- `selectedMonth` holds the current value for the selected month for Excel document generation: `0` (January) to `11` (December) - it has a default value of `new Date().getMonth()` (current month);
- `selectedYear` holds the current value for the selected year for Excel document generation: `2024` (default) - it has a default value of `new Date().getFullYear()` (current year);
- `extractedCourses` holds the array of extracted activities from the uploaded Excel timetable
- `loggedInUser` holds the username of the currently logged-in Nextcloud user
*`localStorage` is a property that allows JavaScript/TypeScript sites and apps to save key-value pairs in a web browser with no expiration date. This means the data stored persists even after the user closes the browser or restarts the computer.* (https://blog.logrocket.com/localstorage-javascript-complete-guide/) It basically acts as a simple database stored directly in the browser. I use `localStorage` multiple times in this app for a better UX (for example, to retain the last used month and year for the calendar). `localStorage` works in a simple manner with the functions `localStorage.getItem(key)`, `localStorage.setItem(key, value)` in order to interact with the stored data.
Example (storing the current active tab so if the user refreshes the page, for example, it stores the state of the `activeTab`):
```javascript
watch(activeTab, (newTab) => {
    localStorage.setItem('dcti_active_tab', newTab)
})
```
- Because data is stored in localStorage as strings, `readStoredNumber(key, fallback)` uses `Number.parseInt()` to convert the stored string back to a number and also provides a fallback value if the stored string is not a valid number. 
- `onMounted()` registers a callback to be called after the component has been mounted (https://vuejs.org/api/composition-api-lifecycle). That means that when the app is initialized and mounted to the DOM, a callback function is executed (the one associated with `onMounted()`). In my case, the `onMounted()` callback function first gets the `savedTab` from `localStorage` and assigns it to `activeTab` so the previously opened tab is selected. It also reads the values for the last selected month and year to assign them to the `selectedMonth` and `selectedYear` reactive variables, respectively, using the `readStoredNumber` helper function. Nextcloud automatically injects a JavaScript object called `OC` into the browser which contains various utilities and data about the current user's Nextcloud session (https://docs.nextcloud.com/server/latest/developer_manual/digging_deeper/javascript-apis.html) (it says in their documentation that it is not safe to use `OC` but they have not changed the `getCurrentUser` function in over 10 years and many community apps use it, so they assure backwards compatibility). `window` represents the root object of the browser and has various properties and methods that can be used to interact with the browser. The `OC` object is a property of the `window` object. So, using `window.OC.getCurrentUser()`, the username of the currently logged in user is extracted and assigned to the reactive variable `loggedInUser`. This is the end of the `onMounted()` callback function.
- Multiple functions that handle sidebar visibility are used: `hideSidebar()`, `openSidebar()`, `toggleSidebar()`. I have done this to enhance the main page visibility so the user can close the sidebar if they want for more space. Each of these functions use the `isSidebarHidden` reactive variable and the Nextcloud sidebar (down in the `template` section) reacts based of these variables using the `v-show="!isSidebarHidden"` directive. When the variable becomes `true`, Vue automatically hides the sidebar element from the page. Because the Nextcloud implicit styles force the main content page (`.app-content`) to have a fixed left margin to always leave space for the sidebar, even closing the sidebar would leave empty space there. To solve this, the functions add and remove the `dcti-hide-sidebar` CSS class which encapsulates the `.app-content` down in the `style` section. `toggleSidebar()` function toggles the sidebar by checking the value of the `isSidebarHidden` reactive variable. If the sidebar is hidden, it opens it by calling `openSidebar()`. If the sidebar is not hidden, it hides it by calling `hideSidebar()`.
- `resetCalendarToToday()` gets the current date details and sets the calendar values to the current date. It assigns the date values to `selectedYear` and `selectedMonth`.
- Below, there are multiple handler functions that are used by the custom events emitted by child components. In Vue, the child components communicate with the parent component using events. A parent component can listen for events emitted by a child component by using the `v-on` directive or the `@` shorthand (https://vuejs.org/guide/components/events). For example, `handleGoToView` below listens for the custom event `go-to-view` emitted by the `TimetableData` child component. When this event is emitted by `TimetableData`, the `handleGoToView` function is called in `App`. The function `handleGoToView(dataPayload)` responds to the event of successful data parsing and activity extraction in `TimetableData` and the user clicks on the "Next" button and also responds to the the user hitting the "Back" button in `DocumentDownload`. It sets the received extracted activities (`dataPayload`) to the reactive variable `extractedCourses`, resets the calendar to today's date using `resetCalendarToToday()`, assigns the `view` value to `activeTab` and opens the sidebar using `openSidebar()` (because the timetable upload process automatically closes it so the table from `TimetableData` has more space on the screen). `handleGoToDownload(dataPayload)` is called when the user presses the "Next" button from the calendar view and sets the `selectedMonth` and `selectedYear` values to the ones in the `dataPayload` (this payload is set in the `navigateToDownload()` function in `TimetablueView.vue`); it also sets the `activeTab` to `'download'` and makes sure the sidebar is open using `openSidebar()`. 
- Example of event flow for pressing the "Next: Generate Documents" button in `TimetableView`:
```mermaid
sequenceDiagram
    autonumber
    actor User as User (Browser)
    participant CH as CalendarHeader.vue (Child of TimetableView)
    participant TV as TimetableView.vue (Child of App)
    participant App as App.vue (Parent / Root)
    participant DD as DocumentDownload.vue (Child of App)

    User->>CH: Click on "Next: Generate Documents" button
    Note over CH: Triggers local @click handler
    CH-->>TV: Emits custom event: @goToDownload (simple signal)
    Note over TV: Triggers navigateToDownload() function
    Note over TV: Reads current state: currentMonth.value and currentYear.value
    TV-->>App: Emits custom event: @goToDownload with payload: { month, year }
    Note over App: Triggers handleGoToDownload(dataPayload)
    Note over App: Updates selectedMonth.value & selectedYear.value
    Note over App: Sets activeTab.value = 'download'
    Note over App: Opens the sidebar (openSidebar)
    App->>DD: Renders the download view<br/>passing the new props (:month, :year)
    DD-->>User: Displays download forms pre-filled with the selected month/year
```
- The `handleGoToUpload()` function is called when the "Back" button is pressed in the the calendar view. It sets the `activeTab` to `'data'` and makes sure the sidebar is open using `openSidebar()`.

- The **`<template>`** section in this file is where the HTML structure of the component is defined. It uses official Nextcloud Vue components from the `@nextcloud/vue` library to create a consistent UI across the application. It acts as a visual router by dynamically displaying the `NcAppNavigation` component (for the sidebar) and the `NcAppContent` component (for the main content area) which can display one of the three main pages:
1.  **`TimetableData`** - Upload timetable data
2.  **`TimetableView`** - Calendar view
3.  **`DocumentDownload`** - Download documents
- Every Nextcloud Vue app has a base structure represented by `NcContent`. It is the parent container of the whole app and the `app-name` attribute tells Nextcloud the id of the app to associate global styles with it. Internally, it is separated into two big components: `NcAppNavigation` and `NcAppContent`:
1.  **`NcAppNavigation`** - The sidebar navigation component, which is used to navigate between the different sections of the app.
    - The visibility of the sidebar is reactively controlled by the `isSidebarHidden` variable.
    - Three `NcAppNavigationItem` components are used to display the three sections of the app:
        - `TimetableData` (`id=nav-upload`): active when `activeTab.value === 'data'`; on click, it changes `activeTab` to `'data'`; it contains a native Nextcloud icon `"icon-upload"`
        - `TimetableView` (`id=nav-calendar`): active when `activeTab.value === 'calendar'`; on click, it calls `handleGoToView()`; it contains a native Nextcloud icon `"icon-calendar-dark"`
        - `DocumentDownload` (`id=nav-download`): active when `activeTab.value === 'download'`; on click, it changes `activeTab` to `'download'`; it contains a native Nextcloud icon `"icon-download"`
    - The sidebar options are highlighted when `:active="activeTab === 'data'"`, `:active="activeTab === 'calendar'"` or `:active="activeTab === 'download'"` is true.
    - *Props (short for "properties") are custom attributes used to pass data from a parent component down to a child component. This system creates a one-way data flow, meaning the child component can read the data but cannot modify it directly. By using props, you can create reusable child components that change their look or behavior based on the information the parent sends them.*(https://vuejs.org/guide/components/props)(https://www.w3schools.com/vue/vue_v-bind.php)
    - So basically, in Vue, props are used for parent -> child communication and events are used for child -> parent communication.
2.  **`NcAppContent`** - The main content area component, which is used to display the content of the current section.
    - The hamburger button in the top-left corner of the sidebar (which is part of the `NcAppNavigation` component) is used to toggle the visibility of the sidebar. It only appears when the sidebar is hidden (`v-if="isSidebarHidden"`) and when the user clicks it, it calls `toggleSidebar()` which brings the sidebar back on the screen.
    - Depending on the value of `activeTab`, Vue renders one of the three child components: `TimetableData`, `TimetableView` or `DocumentDownload`. If one component is not rendered, it is not in the DOM. This is handled by Vue and assures better performance.
        - `<TimetableData>`: is displayed when `activeTab.value === 'data'`; listens to `@goToView` and calls `handleGoToView()` when the user presses the "Next" button from this component (the event is emitted); it also listens to `@fileUploaded` and calls `hideSidebar()` on it: when the Excel file has been uploaded, I wanted to hide the sidebar so the table of extracted activities from the timetable is more visible.
        - `<TimetableView>`: is displayed when `activeTab.value === 'view'`; it uses props to send the extracted activities and the logged-in user display name to the calendar view (`:courses="extractedCourses" :user="loggedInUser"`); it clears the `extractedCourses` array when the courses are successfully imported into the database for memory efficiency (`@coursesImported`); it handles the `@goToDownload` and `@goToUpload` events by calling the corresponding functions (`handleGoToDownload()` and `handleGoToUpload()`, respectively).
        - `<DocumentDownload>`: is displayed when `activeTab.value === 'download'`; it uses props to send the logged-in user display name, the selected month, and the selected year (`:user="loggedInUser" :month="selectedMonth" :year="selectedYear"`); it listens to `@goToView` to trigger navigation back to the calendar view.
- The `App.vue` component defines custom global CSS styles that in the **`<style>`** override default Nextcloud styling to allow toggle behavior for the sidebar and define the presentation of the toggle button (because for some buggy reason the Nextcloud button wouldn't show up when I closed the sidebar programatically):
- Sidebar Visibility Overrides:
   - `body.dcti-hide-sidebar .app-navigation`: Hides the sidebar navigation panel and reduces its width to `0` when the `dcti-hide-sidebar` class is active on the `body` element.
   - `body.dcti-hide-sidebar .app-content`: Adjusts the left margin of the main content area to `0` and increases its width to `100%` with a smooth transition, utilizing the full screen area.
- Toggle Button (`.custom-toggle-btn`): Styled as an absolutely-positioned floating button in the top-left corner (`top: 16px; left: 16px`). Uses Nextcloud CSS variables (such as `var(--color-primary)`) for branding colors and contains a hover state with a smooth background color transition to `var(--color-primary-dark)`.

- The component hierarchy:
```mermaid
graph TD
    %% Root Component
    App["App.vue (Root)"]
    
    %% Main Panels/Views (Direct Children of App)
    TD["TimetableData.vue (Panel 1: Upload)"]
    TV["TimetableView.vue (Panel 2: Calendar)"]
    DD["DocumentDownload.vue (Panel 3: Export)"]
    
    App --> TD
    App --> TV
    App --> DD
    
    %% Child components of TimetableData
    subgraph TimetableData Components
        TD --> FUS["FileUploadSection.vue"]
        TD --> ECT["ExtractedCoursesTable.vue"]
        TD --> IM["InfoModal.vue"]
    end
    
    %% Child components of TimetableView
    subgraph TimetableView Components
        TV --> CH["CalendarHeader.vue"]
        TV --> CG["CalendarGrid.vue"]
        TV --> AM["ActivityModal.vue"]
        TV --> ESM["EditScopeModal.vue"]
    end
    
    %% Child components of DocumentDownload
    subgraph DocumentDownload Components
        DD --> DDH["DocumentDownloadHeader.vue"]
        DD --> DDC["DocumentDownloadCards.vue"]
        DD --> DS["DocumentSettings.vue"]
        DD --> LP["LeavePeriods.vue"]
        DD --> DO["DocumentObservations.vue"]
        DD --> AF["AppFooter.vue"]
    end

    %% Styles
    classDef root fill:#4f5d75,stroke:#2d3142,stroke-width:2px,color:#fff;
    classDef views fill:#005f73,stroke:#001219,stroke-width:2px,color:#fff;
    classDef components fill:#e9d8a6,stroke:#9b2226,stroke-width:1px,color:#000;
    
    class App root;
    class TD,TV,DD views;
    class FUS,ECT,IM,CH,CG,AM,ESM,DDH,DDC,DS,LP,DO,AF components;
```

## [src/views/TimetableData.vue](../src/views/TimetableData.vue)

- This is the first main panel of the app, and it is used to upload the Excel timetable file into the app, which extracts all the activities from the timetable and displays them in a table for the user to edit, add and claim activities before sending them to the calendar view and database.

- The **`<script>`** section imports 3 child components that are used in this parent one:
```ts
import FileUploadSection from '../components/TimetableData/FileUploadSection.vue' // the section responsible for the upload form
import ExtractedCoursesTable from '../components/TimetableData/ExtractedCoursesTable.vue' // the interactive table where the user can edit/delete/claim extracted activities from the timetable
import InfoModal from '../components/TimetableData/InfoModal.vue' // the modal that displays general information about the ideal structure of the Excel file 
```
- This component uses reactive (`ref()`) variables to handle what's shown on the screen:
- `coursesList` stores the array of extracted activities from the uploaded Excel timetable (initially empty)
- `currentUser` holds the username of the currently logged-in Nextcloud user
- `showInfoModal` - controls the visibility of the `InfoModal` child component
- This component also emits (`defineEmits()`) the following events to parent components:
- `goToView`: emitted when user finishes editing/adding/claiming activities from the table and clicks the "Next" button, sending the list of extracted activities as payload
- `fileUploaded`: emitted when a new file has been successfully uploaded and extracted, used to trigger the hide sidebar in `App.vue` for more space
- `showToast(message: string)` is imported from `src/utils/toastUtils.ts` and is used to show toast notifications (for example when courses are automatically assigned to the user).
- The `navigateToNextStep()` function emits the `'goToView'` event for the parent component `App.vue`, passing the list of extracted activities (`coursesList.value`) and the current logged-in user (`currentUser.value`) as a payload, determining the transfer of the extracted and claimed activities to the calendar view.
- `handleUploadComplete(data: { courses: Course[], user: string })` is a function which is called by `FileUploadSection.vue` when the user successfully uploads an Excel file. It saves the received data as parameters in `currentUser` and `coursesList`. It automatically filters the activities for the current user using the previously described `isMyCourse()` function and also does a time overlap check for the activities that are filtered for the current user using their `start_time` and `end_time`. The non-overlapping activities are saved in `myCoursesToSave`. It also shows a toast notification using `showToast()` with the number of activities assigned to the current logged in user and emits the `fileUploaded'` event for the parent `App.vue` component to hide the sidebar.
- Vue uses `v-bind` or short `:` to associate styles from the `<style>` section with the HTML elements defined in the **`<template>`** section. The `<template>` section of this component is structured into three main elements in a `<div>` container and a `<button>`.
1. `<FileUploadSection />`: It is permanently displayed from the beggining and listens to the `@showInfo` event to open the `InfoModal` child component and `@uploadComplete` to trigger the `handleUploadComplete()` function for data storage and assignment.
2. `<button>`: The "Next: Timetable View" button appears after activities have been extracted (`v-if="coursesList.length > 0"`). It triggers the `@click="navigateToNextStep"` function which emits the `goToView` event to the parent `App.vue` component to change to displayed main panel. It also uses Nextcloud's CSS classes like `class="button primary"`.
3. `ExtractedCoursesTable />`: This is the table where the extracted activities from the timetable is shown, being also visible only after activities have been extracted. `v-model` provides us with a two-way binding, meaning that the form input elements update the Vue data instance, and a change in the Vue instance data updates the inputs (https://www.w3schools.com/vue/vue_v-model.php). In this case, `v-model:coursesList="coursesList"` is used to allow the table to modify the `coursesList` directly and have that modification reflected in the `coursesList` ref in `TimetableData.vue` (for ex. when a user claims a course or deletes one from the table). The`v-model` automatically sends `coursesList` as a prop to the `ExtractedCoursesTable` component and listens to an `update` type of event from the child component to update the local variable. The `currentUser` is also being passed down through a prop to the child component.
4. `<InfoModal />`: Appears when `showInfoModal` becomes true due to the `showInfo` event emitted from `FileUploadSection`. On `@close`, `showInfoModal` is set to `false` to hide the modal.
- The **`<style>`** section of this file contains basic CSS styling for `<FileUploadSection />`'s `<div>`.

### [src/components/TimetableData/FileUploadSection.vue](../src/components/TimetableData/FileUploadSection.vue)

- This is a sub-component of `TimetableData.vue`, and as its name suggests, it is responsible for handling the upload of the Excel timetable file, sending it to the backend, processing the response and normalizing the data before passing it down to the rest of the app.

- The **`<script>`** section emits the following events: `'uploadComplete'` (which sends the extracted and normalized data to the parent component), `'showInfo'` (which opens the `InfoModal` child component) and `'submitForm'` (which submits the form to the backend).
- This component uses the following reactive (`ref()`) variabiles:
    - `fileInput`: `ref<HTMLInputElement | null>(null)`, which is a reference to the HTML input element that handles file uploads
    - `uploadStatus`: `ref('')`, which is a reference to the upload status which renders the text shown in the UI like "Uploading...", "File uploaded successfully!" or error messages
- The `hasResponseData(error: any)` function is a TypeScript type guard which verifies at runtime is an error object caught in a `catch` block has a correct response with error data. This allows TypeScript to safely access `error.response.data.error` in the `catch` block without type errors. For example, without this function, trying to access `error.response.data.error` directly would result in a TypeScript error because the compiler doesn't know if the `error` object has a `response` property or if that `response` object has a `data` property or if that `data` object has an `error` property.
- `submitForm` is the main function here which is `async` and it is called upon form submission. It first verifies if the user uploaded a file and shows a message through `uploadStatus` variable. Because Excel files cannot be sent directly through JSON responses, I decided to use `FormData` to send the file to the backend. `FormData` is native to the browser and sends data in `multipart/form-data` format which is suitable for file uploads. Then the function proceeds with a `POST` API call to the backend (using `await` to do it asynchronously):
```typescript
const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/upload-excel'), formData, {
    headers: {
        'Content-Type': 'multipart/form-data'
    }
})
```
- The backend parses the Excel file and returns the extracted activities in a JSON response to the frontend. The function parses and normalizes the activities received from the backend in a standard format (time must be in `HH:MM` format, activity types must be in the format like `'Curs'`, `'Seminar'`, `'Laborator'`, `'Proiect'`, etc.) and updates `uploadStatus` with `"File uploaded successfully!"` and emits the `uploadComplete` event sending the extracted activities to the parent component. Errors are also handled in the `catch` block: if the upload fails, the backend will send a message; if this message is not received correctly the frontend automatically shows an error message. The `uploadStatus` variable is also used to display errors.
- The **`<template>`** section contains a title (`<h2>`) and a button to the open the info modal for the ideal timetable format, a description (`<p>`), the main `<form>` with the `"post"` method and the calling of the function `submitForm` through `@submit.prevent="submitForm"` (which also prevents the default browser behavior of reloading the page when a form is submitted). The element `<input id="file" name="file" type="file" accept=".xlsx" ref="fileInput" />` accepts only `.xlsx` files and is bound to the `fileInput` variable. The upload `<button>` is also present and a `<div>` conditioned by `v-if="uploadStatus"` displaying the status of the upload described above: `<p>{{ uploadStatus }}</p>`
- The **`<style>`** section of this file contains basic CSS styling and the CSS classes are accessed in the template using `:class="$style.className"`.
    - `.form`: Aligns elements vertically (`flex-direction: column`) with a constant spacing between them (`gap: 16px`) and a maximum width of `400px`.
    - `.inputGroup input`: Configures the appearance of the file selection input, using Nextcloud's global CSS variables for colors and borders (`var(--color-border)`, `var(--color-main-background)`, etc.), which ensures compatibility with Nextcloud's Dark Mode or custom themes chosen by the user.
    - `.status`: A separate, dark-colored box with white text that stands out clearly to show the status of the upload process.

### [src/components/TimetableData/InfoModal.vue](../src/components/TimetableData/InfoModal.vue)
- This represents a modal that is displayed when the user clicks the "See ideal timetable format" button in the `FileUploadSection`. It is a child component of `TimetableData.vue` and is opened from `FileUploadSection.vue`. It represents the info about the ideal Excel file timetable format, for the activities to be extracted completely and correctly.
- The **`<script>`** defines a single event: `'close'` that is emitted when the user clicks the close button, and the parent component (`TimetableData.vue`) handles this event by setting the `showInfoModal` variable to `false` which hides the modal. 
- The **`<template>`** section contains the overlay and the content of the modal. `@click.self="$emit('close')"` is used for better UX. This event is triggered only when the overlay is clicked, not when the modal content is clicked. The `<div :class="$style.modalContent">` contains the info content of the model using HTML headers, paragraphs and lists styled directly in their tags using `style=`. The close `<button>` emits the close event which is handled by the parent component (`@click="$emit('close')"`).
- The **`<style>`** section contains basic CSS styling for the modal overlay and content, using Nextcloud's global CSS variables for colors and borders to ensure theme compatibility and integration.

### [src/components/TimetableData/ExtractedCoursesTable.vue](../src/components/TimetableData/ExtractedCoursesTable.vue)
- This file represents the table where the extracted activities are displayed before being transferred to the calendar view and database. The user can add/delete/claim/edit activities through the UI of the table. They can also search and filter activities which only belongs to them.
- The **`<script>`** section contains the state variables and functions for editing and deleting activities, claiming activities (which marks them as belonging to the current user), adding new activities and updating the table when needed. It uses the following variables:
    - The component receives as props `coursesList` and `currentUser`.
    - It emits the the `update:coursesList` event which is handled by the parent component (`TimetableData.vue`) and updates the `coursesList` variable in the parent component through two-way data binding.
    - Internally, it uses the `internalCourses` computed variable which is a two-way computed property that wraps `props.coursesList` and synchronizes changes with the parent component. This is useful because it allows the component to directly modify the list locally without needing to emit an event for every single change, and the parent component is automatically notified through the computed property's setter.
    - `editingIndex`: retains the index of the activity that is currently being edited in the table
    - `editForm`: an temporary object in which the modified activity data is stored until the user clicks "Save"; this prevents the app from updated the official list of activities on every key typed by the user
    - `newCourse`: retains the data introduced in the add form of a new activity (the last row in the table); it has default values
    - `showOnlyMyCourses`: boolean variable tied to a checkbox to show only the activities where the assigned `staff` of the activity matches the `currentUser` prop.
    - `searchQuery`: string variable that is used to search for specific activities in the table.
    - `filteredCoursesList`: computed variable that filters the list of activities using the the function `isMyCourse()` which checks if the name of the staff of the course matches the name of the currently logged in Nextcloud user and using the `searchQuery` variable to filter the list based on the search query using `course.property.includes(searchQuery.value)` for each of the properties of the activity.
- `getOriginalIndex(fileredIndex: number)` finds the original index of an activity from `filteredCoursesList` in `internalCourses` (the original list of activities).
- `parseHour(timeString?: string)` is a helper function that parses a "HH:MM" time string and returns the hour as an integer (e.g. "08:00" -> 8).
- `checkOverlap(day: string, startHour: number, endHour: number, excludeIndex: number = -1)` checks if the start hour and end hour of an activity on the same day overlap when the user clicks on "Claim", because two activities cannot be done at the same time in the timekeeping documents. It first filters the activities of the current user using `isMyCourse()` and then iterates through this list and if it finds an activity that is on the same day and the start hour and end hour of this activity overlap with the start hour and end hour of the activity that the user is trying to claim, it returns `true` (`startHour < cEnd && endHour > cStart`), else it returns `false`.
- `updateEditDuration()` and `updateNewCourseDuration()`: automatically calculates the duration in hours between `start_time` and `end_time` using the function `calculateDuration()`.
- `deleteCourse(index: number)`: deletes the activity at the specified index by finding the original index of the activity to delete from the filtered list and then removing it by creating an `updated` version of `internalCourses` (every time `internalCourses` is modified, `coursesList` in the `TimetableData` parent component is modified too because of the two-way binding).
- `startEdit(index: number)` and `cancelEdit()`: are used to toggle the edit mode for activities. `startEdit()` sets the `editingIndex` to the index of the activity that is being edited and copies the activity's data to `editForm`. `cancelEdit()` resets the `editingIndex` to `null` and clears the `editForm`.
- `saveEdit()`: is used to save the edited activity when the user clicks "Save". It first checks if the original activity that was being edited still exists and then checks that the selected `start_time` is before `end_time` then updates the activity list similarly to `deleteCourse()`.
- `addCourse()`: validates the new activity data from `newCourse` and updates the `internalCourses` activity list by adding the new activity. It also resets the `newCourse` variable with the predefined values for the add form.
- `claimCourse(course: Course, index: number)` is used then the user clicks "Claim" on an activity. It first checks for time conflicts with the other claimed activities of the user using `checkOverlap()` and if there are no conflicts it updates the activity list `internalCourses` by adding the course to the list of courses claimed by the current user.
- The **`<template>`** section of the file contains the containers `<div :class="$style.coursesContainer">` of the table including:
    - `<div :class="$style.tableHeader">` contains the header of the table which inludes:
        - `<div :class="$style.headerTextContent">` that contains additional instructions and info for the user about how the table is used
        - `<div :class="$style.headerActions">` that contains the search bar (`<input type="text" v-model="searchQuery" :placeholder="..." ... />`) which is used to search for specific activities in the table and a checkbox (`<input type="checkbox" v-model="showOnlyMyCourses" ... />`) which is used to filter the list to show only the activities of the current user; `v-model` is used for two-way data binding here, so whenever the user types in the search bar or clicks the checkbox, the corresponding variable `searchQuery` or `showOnlyMyCourses` is updated automatically
    - `<div :class="$style.tableWrapper">` contains the activity table (`<table>`) header:
        ```html
            <thead>
                <tr>
                    <th>Activity Name</th>
                    <th>Type</th>
                    <th>Staff</th>
                    <th>Location</th>
                    <th>Day</th>
                    <th>Interval</th>
                    <th>Duration (hours)</th>
                    <th>Actions</th>
                </tr>
            </thead>
        ```
        - It also contains the body (`<tbody>`) of the table which is where the activities are displayed. Each row is rendered dynamically by iterating through the `filteredCoursesList` activity list using the `v-for` directive. Each row uses a conditional `v-if` that tells it to render either the edit form of an activity (`editingIndex === getOriginalIndex(index)`) or the standard display of an activity (`editingIndex !== getOriginalIndex(index)`). When in editing mode, each cell in the row of the table that is being edited contains input that is binded using `v-model` with the `editForm` variable along with the "Save" and "Cancel" buttons, each with their own events if needed.
        - Example of cell of a row while it is being edited (this one is for the day of the activity):
        ```html
        <td>
            <select v-model="editForm.day">
                <option v-for="d in daysOfWeek" :key="d" :value="d">{{ d }}</option>
            </select>
        </td>
        ```
        - Example of the buttons in the row while it is being edited:
        ```html
        <td :class="$style.actionsCells">
            <button type="button" @click="saveEdit" class="button primary" title="Save">Save</button>
            <button type="button" @click="cancelEdit" class="button" title="Cancel">Cancel</button>
        </td>
        ```
        - If the the row is not in the editing mode ( `editingIndex !== getOriginalIndex(index)` ), the row is rendered, displaying in each cell the extracted activity data (` <td :title="course.activity">{{ course.activity }}</td>`, ..., `<td>{{ course.duration_hours }}</td>`) along with the "Edit" button (which triggers the edit mode `@click="startEdit(index)"`), "Claim" button (if the course is not claimed already by the current user) and the "Delete" button (which triggers deletion of activity from the table `@click="deleteCourse(index)"`).
        - The last row of the table is always the add row where the user can add a new activity to the table. It contains empty `<input>` fields similar to the edit form and an "Add Course" button (`@click="addCourse"`) which adds the new activity to the list. The temporary data from the `<input>` fields is stored in the `newCourse` variable which is added to `internalCourses` when the user clicks the "Add Course" button, in the `addCourse()` function.
- The **`<style>`** section of this file contains the CSS styles for the table. It uses CSS Modules, meaning that classes are accessed securely through `:class="$style.className"`. It is structured as follows:
    - `.coursesContainer` handles the main container styling.
    - `.tableWrapper` manages the adaptive and scrollable layout of the table, allowing vertical and horizontal scroll fallback (`max-height: 400px`, `overflow: auto`).
    - **Sticky elements**:
        - The first column (`thead th:first-child`, `td:first-child`) is sticky to the left side of the screen (`position: sticky; left: 0; z-index: 6;`) with a subtle box-shadow, allowing the user to easily read the activity name while scrolling horizontally.
        - The last column containing the actions is sticky to the right side of the screen (`position: sticky; right: 0;`).
        - The table header (`thead th`) is sticky to the top (`top: 0; z-index: 10;`) so that it remains visible when scrolling down the list.
    - **Nextcloud Theme Integration**: Colors, backgrounds, and borders utilize Nextcloud's global CSS variables (e.g. `var(--color-border)`, `var(--color-main-background)`, and `var(--color-background-dark)`), ensuring the table automatically integrates with the user's selected theme and Dark Mode.



