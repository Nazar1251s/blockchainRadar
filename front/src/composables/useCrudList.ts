import { ref, watch, type Ref, type WatchSource } from 'vue'
import type { Collection, Entity, Query } from '@/api/resource'
import { useNoticeStore } from '@/stores/notice'

interface Listable<T extends Entity> {
  list: (query?: Query) => Promise<Collection<T>>
}

/** Сторінка списку з пагінацією, фільтрами і пошуком. */
export function useCrudList<T extends Entity>(
  resource: Listable<T>,
  options: {
    /** Параметри фільтрів; порожні значення пропускаються */
    query?: () => Record<string, string | null | undefined>
    /** Зміна будь-якого — одразу перша сторінка */
    filters?: WatchSource[]
    /** Те саме, але із затримкою, поки користувач друкує */
    search?: WatchSource[]
  } = {},
) {
  const notice = useNoticeStore()
  const items = ref([]) as Ref<T[]>
  const total = ref(0)
  const page = ref(1)
  const itemsPerPage = ref(25)
  const loading = ref(false)

  // Відповідь застарілого запиту не має перезаписати новішу
  let lastRequest = 0

  async function reload() {
    const current = ++lastRequest
    loading.value = true
    try {
      const query: Query = { page: page.value, itemsPerPage: itemsPerPage.value }
      for (const [key, value] of Object.entries(options.query?.() ?? {})) {
        const trimmed = value?.trim()
        if (trimmed) query[key] = trimmed
      }
      const { member, totalItems } = await resource.list(query)
      if (current !== lastRequest) return
      items.value = member
      total.value = totalItems
      // Видалили останній запис на сторінці: повертаємось на попередню
      if (!member.length && page.value > 1) page.value--
    } catch (e) {
      if (current === lastRequest) notice.error(e)
    } finally {
      if (current === lastRequest) loading.value = false
    }
  }

  function resetPage() {
    if (page.value === 1) reload()
    else page.value = 1
  }

  watch([page, itemsPerPage], reload)
  if (options.filters?.length) watch(options.filters, resetPage)

  let searchTimer: ReturnType<typeof setTimeout> | undefined
  if (options.search?.length) {
    watch(options.search, () => {
      clearTimeout(searchTimer)
      searchTimer = setTimeout(resetPage, 300)
    })
  }

  return { items, total, page, itemsPerPage, loading, reload, resetPage }
}
