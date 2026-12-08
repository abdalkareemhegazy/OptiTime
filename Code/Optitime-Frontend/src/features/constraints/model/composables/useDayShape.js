import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { constraintsService } from '@/features/constraints/api/constraints.service'

const KEY = 'pages.constraintsManagement.shape'

function toMinutes(time) {
  const match = /^(\d{1,2}):(\d{2})$/.exec(`${time ?? ''}`.trim())
  return match ? Number(match[1]) * 60 + Number(match[2]) : NaN
}

/**
 * The shape of each teaching day, while it is being edited.
 *
 * A day with no stretches is open from the first hour to the last — which is
 * what every week meant before days could be shaped — so the screen offers
 * "open all day" as the ordinary state rather than as something missing.
 */
export function useDayShape() {
  const { t } = useI18n()

  const slots = ref([])
  const saved = ref('[]')
  const kinds = ref(['standard'])
  const studyDays = ref([])
  const bounds = ref({ start: '08:00', end: '16:00' })
  const maxPerDay = ref(6)
  const loading = ref(false)
  const loadError = ref('')

  const dirty = computed(() => JSON.stringify(slots.value.map(toPayload)) !== saved.value)

  /** The stretches of one day, in the order they run. */
  function forDay(day) {
    return slots.value
      .filter((slot) => slot.day_value === day)
      .sort((a, b) => toMinutes(a.starts_at) - toMinutes(b.starts_at))
  }

  /** What is wrong with each stretch, by row key. */
  const issues = computed(() => {
    const found = {}
    const low = toMinutes(bounds.value.start)
    const high = toMinutes(bounds.value.end)

    for (const slot of slots.value) {
      const from = toMinutes(slot.starts_at)
      const to = toMinutes(slot.ends_at)
      if (!Number.isFinite(from) || !Number.isFinite(to)) {
        found[slot.key] = t(`${KEY}.issues.invalid`)
        continue
      }
      if (to <= from) {
        found[slot.key] = t(`${KEY}.issues.backwards`)
        continue
      }
      if (from < low || to > high) {
        found[slot.key] = t(`${KEY}.issues.outside`, {
          from: bounds.value.start,
          to: bounds.value.end,
        })
        continue
      }
      const clash = forDay(slot.day_value).find(
        (other) =>
          other.key !== slot.key &&
          from < toMinutes(other.ends_at) &&
          toMinutes(other.starts_at) < to,
      )
      if (clash) found[slot.key] = t(`${KEY}.issues.overlap`)
    }
    return found
  })

  const valid = computed(() => Object.keys(issues.value).length === 0)

  function toPayload(slot) {
    return {
      id: slot.id ?? null,
      day_value: slot.day_value,
      starts_at: slot.starts_at,
      ends_at: slot.ends_at,
      kind: slot.kind,
      is_active: slot.is_active !== false,
      sort: Number(slot.sort) || 0,
    }
  }

  function adopt(answer) {
    slots.value = (answer.slots ?? []).map((row, index) => ({
      ...row,
      key: `${row.id ?? `row-${index}`}`,
    }))
    kinds.value = answer.kinds ?? ['standard']
    studyDays.value = answer.study_days ?? []
    bounds.value = { start: answer.day_start ?? '08:00', end: answer.day_end ?? '16:00' }
    maxPerDay.value = Number(answer.max_per_day) || 6
    saved.value = JSON.stringify(slots.value.map(toPayload))
  }

  async function load() {
    if (loading.value) return
    loading.value = true
    loadError.value = ''
    try {
      adopt(await constraintsService.getTimeSlots())
    } catch (error) {
      console.warn('[day shape] could not be loaded', error)
      loadError.value = t(`${KEY}.loadFailed`)
    } finally {
      loading.value = false
    }
  }

  /** Opens a stretch on a day that had none, or adds one beside the others. */
  function add(day) {
    const existing = forDay(day)
    if (existing.length >= maxPerDay.value) return
    const last = existing[existing.length - 1]
    const from = last ? last.ends_at : bounds.value.start
    // An hour long to begin with, and never past the end of the day.
    const to = Math.min(toMinutes(from) + 60, toMinutes(bounds.value.end))

    slots.value = [
      ...slots.value,
      {
        id: null,
        key: `new-${Math.random().toString(36).slice(2, 9)}`,
        day_value: day,
        starts_at: from,
        ends_at: `${String(Math.floor(to / 60)).padStart(2, '0')}:${String(to % 60).padStart(2, '0')}`,
        kind: 'standard',
        is_active: true,
        sort: existing.length,
      },
    ]
  }

  function update(key, changes) {
    slots.value = slots.value.map((slot) => (slot.key === key ? { ...slot, ...changes } : slot))
  }

  function remove(key) {
    slots.value = slots.value.filter((slot) => slot.key !== key)
  }

  function reset() {
    slots.value = JSON.parse(saved.value).map((row, index) => ({
      ...row,
      key: `${row.id ?? `row-${index}`}`,
    }))
  }

  /** @returns {Promise<boolean>} whether the shape is now what is on the server */
  async function save() {
    if (!dirty.value) return true
    if (!valid.value) return false
    try {
      adopt(await constraintsService.updateTimeSlots(slots.value.map(toPayload)))
      return true
    } catch (error) {
      console.warn('[day shape] could not be saved', error)
      return false
    }
  }

  return {
    slots,
    kinds,
    studyDays,
    bounds,
    maxPerDay,
    loading,
    loadError,
    dirty,
    valid,
    issues,
    forDay,
    load,
    add,
    update,
    remove,
    reset,
    save,
  }
}
