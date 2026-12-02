<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { errorMessage } from '@/api/client'
import { useAuthStore } from '@/stores/auth'
import logo from '@/assets/logo.svg'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const email = ref('')
const password = ref('')
const error = ref('')
const loading = ref(false)

async function submit() {
  error.value = ''
  loading.value = true
  try {
    await auth.login(email.value, password.value)
    const to = route.query.redirect
    await router.push(typeof to === 'string' && /^\/(?!\/)/.test(to) ? to : '/admin')
  } catch (e) {
    error.value = errorMessage(e)
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <v-main class="d-flex align-center justify-center">
    <v-card class="pa-6 ma-4" width="400">
      <div class="text-center mb-6">
        <img :src="logo" alt="" width="88" height="88" />
        <h1 class="text-headline-small">Blockchain Radar</h1>
      </div>
      <v-form @submit.prevent="submit">
        <v-text-field v-model="email" label="Email" type="email" autocomplete="username" required />
        <v-text-field
          v-model="password"
          label="Пароль"
          type="password"
          autocomplete="current-password"
          required
        />
        <v-alert v-if="error" class="mb-4" type="error" variant="tonal" :text="error" />
        <v-btn type="submit" color="primary" block :loading="loading">Увійти</v-btn>
      </v-form>
    </v-card>
  </v-main>
</template>
