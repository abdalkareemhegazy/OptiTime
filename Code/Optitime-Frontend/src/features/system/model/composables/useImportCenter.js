import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { saveBlob } from '@/api/client'
import { importsService } from '@/features/system/api/transfers.service'
import { apiErrorCode, apiErrorDetails, describeApiError } from '@/lib/apiErrors'

const KEY = 'system.imports'

/** Where each kind of record is managed once imported. */
export const IMPORT_DESTINATIONS = {
  students: 'students-management',
  instructors: 'instructors-management',
  users: 'users-management',
  courses: 'courses-management',
  rooms: 'rooms-management',
}

export const IMPORT_ICONS = {
  students: 'bi bi-mortarboard',
  instructors: 'bi bi-person-video3',
  users: 'bi bi-people',
  courses: 'bi bi-journal-bookmark',
  rooms: 'bi bi-door-open',
}

/** "max:10" → ["max", "10"] */
export function splitCode(code) {
  const text = String(code ?? '')
  const at = text.indexOf(':')
  return at < 0 ? [text, ''] : [text.slice(0, at), text.slice(at + 1)]
}

/**
 * The import centre's wizard: choose → upload → map → checked → done, and
 * the history of imports.
 */
export function useImportCenter() {
  const { t, te } = useI18n()
  const toast = useToast()

  const types = ref([])
  const history = ref([])
  const step = ref('choose')
  const type = ref('')
  const current = ref(null)
  const preview = ref([])
  const mapping = reactive({})
  const options = reactive({ on_existing: 'skip', mode: 'valid_only' })
  const busy = ref('')
  const uploadError = ref('')

  const typeInfo = computed(() => types.value.find((item) => item.type === type.value) ?? null)
  const fields = computed(() => typeInfo.value?.fields ?? [])
  const headers = computed(() => current.value?.headers ?? [])

  const missingRequired = computed(() =>
    fields.value
      .filter((f) => f.required && (mapping[f.key] === null || mapping[f.key] === undefined))
      .map((f) => f.key),
  )

  const duplicateColumns = computed(() => {
    const used = Object.values(mapping).filter((v) => v !== null && v !== undefined)
    return used.filter((v, i) => used.indexOf(v) !== i)
  })

  async function loadTypes() {
    try {
      types.value = await importsService.getTypes()
    } catch (error) {
      toast.error(describeApiError(error))
    }
  }

  async function loadHistory() {
    try {
      history.value = await importsService.list()
    } catch {
      // The list is secondary; the wizard still works without it.
    }
  }

  function choose(kind) {
    type.value = kind
    step.value = 'upload'
    uploadError.value = ''
  }

  function applyImport(data, rows = null) {
    current.value = data
    if (rows) preview.value = rows
    for (const key of Object.keys(mapping)) delete mapping[key]
    for (const field of fields.value) mapping[field.key] = data?.mapping?.[field.key] ?? null
    options.on_existing = data?.options?.on_existing ?? 'skip'
    options.mode = data?.options?.mode ?? 'valid_only'
  }

  async function upload(file) {
    if (!file || !type.value) return
    uploadError.value = ''
    busy.value = 'upload'
    try {
      const data = await importsService.upload(type.value, file)
      applyImport(data, data.preview ?? [])
      step.value = 'map'
      loadHistory()
    } catch (error) {
      uploadError.value = uploadProblem(error)
    } finally {
      busy.value = ''
    }
  }

  function uploadProblem(error) {
    const code = apiErrorCode(error)
    if (code === 'GEN_FILE_REJECTED') {
      const details = apiErrorDetails(error)
      return t(`${KEY}.upload.rejected.${details.reason || 'content'}`, {
        max: details.max_mb ?? '',
      })
    }
    return describeApiError(error)
  }

  async function check() {
    if (!current.value || missingRequired.value.length || duplicateColumns.value.length) return
    busy.value = 'check'
    try {
      const data = await importsService.check(current.value.id, { ...mapping }, { ...options })
      current.value = data
      step.value = 'checked'
    } catch (error) {
      toast.error(describeApiError(error))
    } finally {
      busy.value = ''
    }
  }

  async function commit() {
    if (!current.value) return
    busy.value = 'commit'
    try {
      current.value = await importsService.commit(current.value.id)
      step.value = 'done'
      if (current.value.status === 'completed') {
        toast.success(
          t(`${KEY}.toasts.done`, {
            n: (current.value.imported_rows || 0) + (current.value.updated_rows || 0),
          }),
        )
      } else {
        toast.error(t(`${KEY}.toasts.failed`))
      }
      loadHistory()
    } catch (error) {
      toast.error(describeApiError(error))
    } finally {
      busy.value = ''
    }
  }

  async function cancel() {
    if (current.value && ['uploaded', 'validated'].includes(current.value.status)) {
      try {
        await importsService.cancel(current.value.id)
      } catch {
        // Leaving the wizard matters more than the record of it.
      }
    }
    reset()
    loadHistory()
  }

  function reset() {
    step.value = 'choose'
    type.value = ''
    current.value = null
    preview.value = []
    uploadError.value = ''
  }

  async function reopen(item) {
    busy.value = `open-${item.id}`
    try {
      const data = await importsService.get(item.id)
      type.value = data.type
      applyImport(data, [])
      step.value =
        data.status === 'uploaded' ? 'map' : data.status === 'validated' ? 'checked' : 'done'
    } catch (error) {
      toast.error(describeApiError(error))
    } finally {
      busy.value = ''
    }
  }

  async function downloadTemplate(kind) {
    busy.value = `tpl-${kind}`
    try {
      const { blob, fileName } = await importsService.template(kind)
      saveBlob(blob, fileName)
    } catch (error) {
      toast.error(describeApiError(error))
    } finally {
      busy.value = ''
    }
  }

  async function downloadReport() {
    if (!current.value) return
    busy.value = 'report'
    try {
      const { blob, fileName } = await importsService.errorReport(current.value)
      saveBlob(blob, fileName)
    } catch (error) {
      toast.error(describeApiError(error))
    } finally {
      busy.value = ''
    }
  }

  function fieldLabel(key) {
    return t(`${KEY}.fields.${key}`)
  }

  function problemText(code) {
    const [name, param] = splitCode(code)
    const key = `${KEY}.problems.${name}`
    return te(key) ? t(key, { value: param }) : t(`${KEY}.problems.unknown`)
  }

  return {
    types,
    history,
    step,
    type,
    typeInfo,
    fields,
    headers,
    current,
    preview,
    mapping,
    options,
    busy,
    uploadError,
    missingRequired,
    duplicateColumns,
    loadTypes,
    loadHistory,
    choose,
    upload,
    check,
    commit,
    cancel,
    reset,
    reopen,
    downloadTemplate,
    downloadReport,
    fieldLabel,
    problemText,
  }
}
