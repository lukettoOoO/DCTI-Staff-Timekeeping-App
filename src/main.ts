import '@nextcloud/dialogs/style.css'
import { createApp } from 'vue'
import App from './views/App.vue'

const app = createApp(App) // create the app instance
app.mount('#dctistafftimekeepingapp') // mount the app to the DOM element with the id 'dctistafftimekeepingapp'
