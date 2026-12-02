import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { authApi, type User } from '@/api/auth'

export const useAuthStore = defineStore('auth', () => {
  const user = ref<User | null>(null)
  const ready = ref(false)
  const isAdmin = computed(() => user.value?.roles.includes('ROLE_ADMIN') ?? false)

  async function fetchUser() {
    user.value = await authApi.me()
    ready.value = true
  }

  async function login(email: string, password: string) {
    await authApi.login(email, password)
    await fetchUser()
  }

  async function logout() {
    await authApi.logout()
    user.value = null
  }

  function clear() {
    user.value = null
  }

  return { user, ready, isAdmin, fetchUser, login, logout, clear }
})
