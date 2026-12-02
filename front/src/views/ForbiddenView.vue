<script setup lang="ts">
import { useLogout } from '@/composables/useLogout'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const { logout, loading } = useLogout()
</script>

<template>
  <v-main class="d-flex align-center justify-center">
    <v-card class="pa-6 ma-4 text-center" width="400">
      <h1 class="text-headline-small mb-4">Немає доступу</h1>
      <p class="mb-6">
        Адмінка доступна лише адміністраторам. Поточний користувач: {{ auth.user?.email }}.
      </p>
      <v-btn color="primary" :loading="loading" @click="logout">Вийти</v-btn>
    </v-card>
  </v-main>
</template>
