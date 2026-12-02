import { ref, type Ref } from 'vue'
import { ApiError } from '@/api/client'
import type { Entity } from '@/api/resource'
import { useNoticeStore } from '@/stores/notice'

interface Removable {
  remove: (iri: string) => Promise<void>
}

/** Підтвердження і видалення запису. */
export function useCrudDelete<T extends Entity>(
  resource: Removable,
  options: {
    onRemoved: () => unknown
    /** Текст для 409: на запис посилаються інші */
    conflict?: string
  },
) {
  const notice = useNoticeStore()
  const item = ref(null) as Ref<T | null>
  const open = ref(false)
  const removing = ref(false)

  function ask(target: T) {
    item.value = target
    open.value = true
  }

  async function remove() {
    if (!item.value || removing.value) return
    removing.value = true
    try {
      await resource.remove(item.value['@id'])
      notice.success('Видалено')
      await options.onRemoved()
    } catch (e) {
      const conflict = e instanceof ApiError && e.status === 409 && options.conflict
      notice.error(conflict || e)
    } finally {
      removing.value = false
      open.value = false
    }
  }

  return { item, open, removing, ask, remove }
}
