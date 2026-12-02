import 'vuetify/styles'
import '@mdi/font/css/materialdesignicons.css'

import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { createVuetify } from 'vuetify'

import { setUnauthorizedHandler } from './api/client'
import App from './App.vue'
import router from './router'
import { useAuthStore } from './stores/auth'

const app = createApp(App)

app.use(createPinia())
setUnauthorizedHandler(async () => {
  useAuthStore().clear()
  const { name, fullPath } = router.currentRoute.value
  if (name !== 'login') await router.push({ name: 'login', query: { redirect: fullPath } })
})
app.use(router)
app.use(createVuetify())

app.mount('#app')
