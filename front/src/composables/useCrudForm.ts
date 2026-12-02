import { ref, type Ref } from 'vue'
import { ApiError, errorMessage } from '@/api/client'
import type { Entity } from '@/api/resource'
import { useNoticeStore } from '@/stores/notice'

interface Writable<T extends Entity, Input> {
  create: (data: Input) => Promise<T>
  update: (iri: string, data: Partial<Input>) => Promise<T>
}

/** Діалог створення і зміни запису. */
export function useCrudForm<T extends Entity, Input extends object>(
  resource: Writable<T, Input>,
  options: {
    empty: () => Input
    toInput: (item: T) => Input
    onSaved: () => unknown
  },
) {
  const notice = useNoticeStore()
  const form = ref(options.empty()) as Ref<Input>
  const editing = ref(null) as Ref<T | null>
  const open = ref(false)
  const saving = ref(false)
  const errors = ref<Record<string, string[]>>({})
  const formError = ref('')

  function resetErrors() {
    errors.value = {}
    formError.value = ''
  }

  function show(item: T | null = null) {
    editing.value = item
    form.value = item ? options.toInput(item) : options.empty()
    resetErrors()
    open.value = true
  }

  async function save() {
    if (saving.value) return
    saving.value = true
    resetErrors()
    try {
      if (editing.value) await resource.update(editing.value['@id'], form.value)
      else await resource.create(form.value)
      open.value = false
      notice.success('Збережено')
      await options.onSaved()
    } catch (e) {
      if (e instanceof ApiError) errors.value = e.violations
      formError.value = errorMessage(e)
    } finally {
      saving.value = false
    }
  }

  return { form, editing, open, saving, errors, formError, show, save }
}
