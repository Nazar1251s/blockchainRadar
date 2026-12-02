import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useNoticeStore } from '@/stores/notice'

export function useLogout() {
  const auth = useAuthStore()
  const notice = useNoticeStore()
  const router = useRouter()
  const loading = ref(false)

  async function logout() {
    loading.value = true
    try {
      await auth.logout()
      await router.push({ name: 'login' })
    } catch (e) {
      notice.error(e)
    } finally {
      loading.value = false
    }
  }

  return { logout, loading }
}
