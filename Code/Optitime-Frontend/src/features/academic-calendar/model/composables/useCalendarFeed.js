import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { academicCalendarService } from '@/features/academic-calendar/api/academicCalendar.service'
import { addDays, toYmd } from '@/lib/clock'
import { useCopied } from '@/lib/copyText'

const KEY = 'pages.academicCalendar.subscribe'

/**
 * The calendar taken away: a file for now, or an address a calendar
 * application keeps fetching. The address's secret is shown once, when it is
 * made; after that only when it was made and last fetched are known, and a
 * lost address is replaced.
 */
export function useCalendarFeed() {
  const { t } = useI18n()
  const toast = useToast()

  const open = ref(false)
  const feed = ref(null)
  const url = ref('')
  const withLectures = ref(true)
  const loading = ref(false)
  const busy = ref(false)
  const downloading = ref(false)
  const confirmingDelete = ref(false)
  const { copied, copy: copyText } = useCopied()

  /** The same address for applications that open `webcal:` links directly. */
  const webcal = computed(() => url.value.replace(/^https?:/, 'webcal:'))
  const google = computed(() =>
    url.value
      ? `https://calendar.google.com/calendar/r?cid=${encodeURIComponent(webcal.value)}`
      : '',
  )

  async function show() {
    open.value = true
    url.value = ''
    copied.value = false
    confirmingDelete.value = false
    loading.value = true
    try {
      feed.value = await academicCalendarService.getFeed()
      if (feed.value) withLectures.value = feed.value.with_lectures !== false
    } catch {
      feed.value = null
    } finally {
      loading.value = false
    }
  }

  function close() {
    if (busy.value) return
    open.value = false
    url.value = ''
  }

  async function download() {
    if (downloading.value) return
    downloading.value = true
    try {
      const today = toYmd()
      await academicCalendarService.download({
        from: addDays(today, -30),
        to: addDays(today, 365),
        lectures: withLectures.value,
      })
    } catch {
      toast.error(t(`${KEY}.errors.download`))
    } finally {
      downloading.value = false
    }
  }

  async function create() {
    if (busy.value) return
    busy.value = true
    copied.value = false
    const replacing = Boolean(feed.value)
    try {
      const made = await academicCalendarService.createFeed(withLectures.value)
      feed.value = made.feed
      url.value = made.url
      toast.success(t(`${KEY}.toasts.${replacing ? 'replaced' : 'created'}`))
    } catch {
      toast.error(t(`${KEY}.errors.create`))
    } finally {
      busy.value = false
    }
  }

  async function remove() {
    if (busy.value) return
    if (!confirmingDelete.value) {
      confirmingDelete.value = true
      return
    }
    busy.value = true
    try {
      await academicCalendarService.deleteFeed()
      feed.value = null
      url.value = ''
      confirmingDelete.value = false
      toast.success(t(`${KEY}.toasts.deleted`))
    } catch {
      toast.error(t(`${KEY}.errors.delete`))
    } finally {
      busy.value = false
    }
  }

  async function copy() {
    if (!(await copyText(url.value))) toast.error(t(`${KEY}.errors.copy`))
  }

  function setWithLectures(value) {
    withLectures.value = Boolean(value)
  }

  return reactive({
    open,
    feed,
    url,
    webcal,
    google,
    withLectures,
    loading,
    busy,
    downloading,
    confirmingDelete,
    copied,
    show,
    close,
    download,
    create,
    remove,
    copy,
    setWithLectures,
    cancelDelete: () => (confirmingDelete.value = false),
  })
}
