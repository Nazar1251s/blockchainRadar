import { ref } from 'vue'
import { defineStore } from 'pinia'
import { errorMessage } from '@/api/client'

/** Спливне повідомлення, показує App.vue. */
export const useNoticeStore = defineStore('notice', () => {
  const open = ref(false)
  const text = ref('')
  const color = ref('success')

  function show(message: string, type: string) {
    text.value = message
    color.value = type
    open.value = true
  }

  const success = (message: string) => show(message, 'success')
  const error = (e: unknown) => show(typeof e === 'string' ? e : errorMessage(e), 'error')

  return { open, text, color, success, error }
})
