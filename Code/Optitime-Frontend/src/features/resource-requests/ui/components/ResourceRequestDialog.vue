<template>
  <AppDialog
    :open="open"
    :title="
      editing
        ? t(`${KEY}.form.editTitle`, { reference: editing.reference })
        : t(`${KEY}.form.title`)
    "
    @close="$emit('close')"
  >
    <div class="rr">
      <!-- Which lecture -->
      <RequestLectureCard
        v-if="lecture && lectureFixed"
        :day-label="dayName(lecture.day)"
        :lecture="lecture"
      />
      <label v-else class="rr__group">
        <span class="rr__label">
          <i class="bi bi-easel2" aria-hidden="true"></i>
          {{ t(`${KEY}.form.lecture`) }}
        </span>
        <span class="rr__select">
          <select v-model="lectureId">
            <option value="" disabled>{{ t(`${KEY}.form.pickLecture`) }}</option>
            <option v-for="choice in sortedLectures" :key="choice.id" :value="choice.id">
              {{ lectureOption(choice) }}
            </option>
          </select>
          <i class="bi bi-chevron-down" aria-hidden="true"></i>
        </span>
      </label>

      <!-- What: a room, equipment, anything else -->
      <fieldset class="rr__group">
        <legend class="rr__label">
          <i class="bi bi-box-seam" aria-hidden="true"></i>
          {{ t(`${KEY}.form.what`) }}
        </legend>
        <div class="rr__types" role="radiogroup">
          <button
            v-for="value in TYPES"
            :key="value"
            type="button"
            role="radio"
            class="tile"
            :class="{ 'is-on': type === value }"
            :aria-checked="type === value ? 'true' : 'false'"
            @click="type = value"
          >
            <i :class="TYPE_ICONS[value]" aria-hidden="true"></i>
            <b>{{ t(`${KEY}.types.${value}`) }}</b>
            <small>{{ t(`${KEY}.form.typeHints.${value}`) }}</small>
          </button>
        </div>
      </fieldset>

      <!-- A room of a kind -->
      <template v-if="type === 'room'">
        <fieldset class="rr__group">
          <legend class="rr__label">{{ t(`${KEY}.form.roomKind`) }}</legend>
          <div class="rr__chips" role="radiogroup">
            <button
              v-for="family in ['', ...ROOM_FAMILIES]"
              :key="family || 'any'"
              type="button"
              role="radio"
              class="chip"
              :class="{ 'is-on': roomFamily === family }"
              :aria-checked="roomFamily === family ? 'true' : 'false'"
              @click="setFamily(family)"
            >
              {{ family ? t(`${KEY}.what.family.${family}`) : t(`${KEY}.what.anyRoom`) }}
            </button>
          </div>
          <span v-if="familyTypes.length > 1" class="rr__select rr__select--small">
            <select v-model="roomType" :aria-label="t(`${KEY}.form.roomType`)">
              <option value="">{{ t(`${KEY}.form.anyOfFamily`) }}</option>
              <option v-for="value in familyTypes" :key="value" :value="value">
                {{ t(`pages.roomsManagement.types.${value}`) }}
              </option>
            </select>
            <i class="bi bi-chevron-down" aria-hidden="true"></i>
          </span>
        </fieldset>

        <fieldset v-if="featureChoices.length" class="rr__group">
          <legend class="rr__label">{{ t(`${KEY}.form.features`) }}</legend>
          <div class="rr__chips">
            <button
              v-for="feature in featureChoices"
              :key="feature.key"
              type="button"
              class="chip"
              :class="{ 'is-on': features.includes(feature.key) }"
              :aria-pressed="features.includes(feature.key) ? 'true' : 'false'"
              @click="toggleFeature(feature.key)"
            >
              <i v-if="feature.icon" :class="feature.icon" aria-hidden="true"></i>
              {{ localName(feature) }}
            </button>
          </div>
        </fieldset>

        <label class="rr__group rr__group--narrow">
          <span class="rr__label">{{ t(`${KEY}.form.seats`) }}</span>
          <input
            v-model.number="minSeats"
            class="rr__input"
            type="number"
            min="1"
            max="2000"
            inputmode="numeric"
            :placeholder="t(`${KEY}.form.seatsPlaceholder`)"
          />
        </label>
      </template>

      <!-- Portable equipment -->
      <template v-else-if="type === 'equipment'">
        <fieldset class="rr__group">
          <legend class="rr__label">{{ t(`${KEY}.form.kind`) }}</legend>
          <p v-if="loadingOptions" class="rr__none">
            <i class="bi bi-arrow-repeat rr__spin" aria-hidden="true"></i>
            {{ t(`${KEY}.form.loadingKinds`) }}
          </p>
          <p v-else-if="!kinds.length" class="rr__none">{{ t(`${KEY}.form.noKinds`) }}</p>
          <div v-else class="rr__kinds" role="radiogroup">
            <button
              v-for="kind in kinds"
              :key="kind.key"
              type="button"
              role="radio"
              class="kind"
              :class="{ 'is-on': kindKey === kind.key }"
              :aria-checked="kindKey === kind.key ? 'true' : 'false'"
              @click="pickKind(kind)"
            >
              <i :class="iconForCategory(kind.category)" aria-hidden="true"></i>
              <b>{{ localName(kind) }}</b>
              <small>{{ t(`${KEY}.form.units`, { count: kind.units }) }}</small>
            </button>
          </div>
        </fieldset>
        <label v-if="chosenKind" class="rr__group rr__group--narrow">
          <span class="rr__label">{{ t(`${KEY}.form.quantity`) }}</span>
          <input
            v-model.number="quantity"
            class="rr__input"
            type="number"
            min="1"
            :max="chosenKind.units"
            inputmode="numeric"
          />
        </label>
      </template>

      <!-- Anything else -->
      <label v-else class="rr__group">
        <span class="rr__label">{{ t(`${KEY}.form.item`) }}</span>
        <input
          v-model="item"
          class="rr__input"
          maxlength="200"
          type="text"
          :placeholder="t(`${KEY}.form.itemPlaceholder`)"
        />
      </label>

      <!-- When: one sitting, or a run of weeks -->
      <fieldset class="rr__group">
        <legend class="rr__label">
          <i class="bi bi-calendar-event" aria-hidden="true"></i>
          {{ t(`${KEY}.form.when`) }}
        </legend>
        <p v-if="!sittings.length" class="rr__none">{{ t(`${KEY}.form.noSittings`) }}</p>
        <template v-else>
          <div class="rr__switch" role="radiogroup">
            <button
              v-for="value in ['one', 'series']"
              :key="value"
              type="button"
              role="radio"
              :class="{ 'is-on': span === value }"
              :aria-checked="span === value ? 'true' : 'false'"
              @click="span = value"
            >
              {{ t(`${KEY}.form.span.${value}`) }}
            </button>
          </div>
          <div v-if="span === 'one'" class="rr__chips" role="radiogroup">
            <button
              v-for="date in sittings.slice(0, shownDates)"
              :key="date"
              type="button"
              role="radio"
              class="chip"
              :class="{ 'is-on': firstDate === date }"
              :aria-checked="firstDate === date ? 'true' : 'false'"
              @click="firstDate = date"
            >
              {{ date === today ? t(`${KEY}.form.today`) : sayDate(date) }}
            </button>
            <button
              v-if="sittings.length > shownDates"
              type="button"
              class="chip chip--more"
              @click="shownDates = sittings.length"
            >
              {{ t(`${KEY}.form.moreDates`, { count: sittings.length - shownDates }) }}
            </button>
          </div>
          <div v-else class="rr__range">
            <label class="rr__range-end">
              <span>{{ t(`${KEY}.form.from`) }}</span>
              <span class="rr__select">
                <select v-model="firstDate">
                  <option v-for="date in sittings" :key="date" :value="date">
                    {{ sayDate(date) }}
                  </option>
                </select>
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
              </span>
            </label>
            <label class="rr__range-end">
              <span>{{ t(`${KEY}.form.until`) }}</span>
              <span class="rr__select">
                <select v-model="lastDate">
                  <option v-for="date in untilChoices" :key="date" :value="date">
                    {{ sayDate(date) }}
                  </option>
                </select>
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
              </span>
            </label>
            <p class="rr__count">
              <i class="bi bi-calendar3-week" aria-hidden="true"></i>
              {{ t(`${KEY}.form.sittingsCount`, { count: chosenCount }) }}
            </p>
          </div>
        </template>
      </fieldset>

      <label class="rr__group">
        <span class="rr__label">
          <i class="bi bi-chat-left-text" aria-hidden="true"></i>
          {{ t(`${KEY}.form.reason`) }}
        </span>
        <textarea
          v-model="reason"
          class="rr__input rr__area"
          maxlength="2000"
          rows="3"
          :placeholder="t(`${KEY}.form.reasonPlaceholder`)"
        ></textarea>
      </label>

      <p v-if="shownProblem" class="rr__problem" role="alert">
        <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
        {{ shownProblem }}
      </p>

      <div class="rr__actions">
        <AppButton type="button" @click="$emit('close')">
          {{ t('common.actions.cancel') }}
        </AppButton>
        <AppButton
          variant="primary"
          type="button"
          :disabled="saving"
          :icon="editing ? 'bi bi-check2' : 'bi bi-send'"
          @click="submit"
        >
          {{ editing ? t(`${KEY}.form.save`) : t(`${KEY}.form.send`) }}
        </AppButton>
      </div>
    </div>
  </AppDialog>
</template>

<script setup>
/**
 * Asking for what a lecture needs beyond its room.
 *
 * It opens on the lecture (chosen here, or already known when it comes from
 * the lecture's details), asks what — a room of a kind with the features it
 * must have, portable equipment of a kind and how many, or anything else in
 * words — then when: one sitting, or every week between two of them (only
 * the dates the lecture is held are offered), and why.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import AppButton from '@/components/common/AppButton.vue'
import AppDialog from '@/components/common/AppDialog.vue'
import { comingSittings, weekdayOf } from '@/features/coordinator-schedule/lib/requestDates'
import RequestLectureCard from '@/features/coordinator-schedule/ui/components/RequestLectureCard.vue'
import { iconForCategory } from '@/features/equipment/lib/equipment'
import { resourceRequestError } from '@/features/resource-requests/lib/resourceRequestErrors'
import {
  KEY,
  ROOM_FAMILIES,
  TYPES,
  TYPE_ICONS,
} from '@/features/resource-requests/lib/resourceRequests'
import { useMyResourceRequestsStore } from '@/features/resource-requests/model/stores/myResourceRequests.store'
import { toMinutes, toYmd } from '@/lib/clock'
import { sayDate } from '@/lib/formats'
import { localName } from '@/lib/names'

const DAY_ORDER = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri']

const props = defineProps({
  open: { type: Boolean, default: false },
  /** The teacher's lectures, as the weekly timetable holds them. */
  lectures: { type: Array, default: () => [] },
  semester: { type: Object, default: null },
  /** The lecture it is for, when known beforehand. */
  presetLecture: { type: Object, default: null },
  /** A request still waiting, to change. */
  editing: { type: Object, default: null },
})

const emit = defineEmits(['close', 'saved'])
const { t } = useI18n()
const toast = useToast()
const store = useMyResourceRequestsStore()

const lectureId = ref('')
const lectureFixed = ref(false)
const type = ref('room')
const roomFamily = ref('lab')
const roomType = ref('')
const features = ref([])
const minSeats = ref('')
const kindKey = ref('')
const quantity = ref(1)
const item = ref('')
const span = ref('one')
const firstDate = ref('')
const lastDate = ref('')
const reason = ref('')
const attempted = ref(false)
const saving = ref(false)
const serverError = ref('')
const loadingOptions = ref(false)
const shownDates = ref(6)

const today = computed(() => toYmd())

const sortedLectures = computed(() =>
  [...props.lectures].sort(
    (a, b) =>
      DAY_ORDER.indexOf(a.day) - DAY_ORDER.indexOf(b.day) || `${a.start}`.localeCompare(b.start),
  ),
)

const lecture = computed(
  () => props.lectures.find((item) => `${item.id}` === `${lectureId.value}`) ?? props.presetLecture,
)

function dayName(day) {
  return day ? t(`common.days.${day}`) : ''
}

function lectureOption(item) {
  return [
    item.course_code,
    item.course_name,
    item.section_name,
    `${dayName(item.day)} ${item.start}–${item.end}`,
  ]
    .filter(Boolean)
    .join(' · ')
}

/** Today's sitting while it is still to end, then the coming ones. */
const sittings = computed(() => {
  const current = lecture.value
  if (!current?.day) return []
  const all = comingSittings(current.day, props.semester, {
    now: new Date(Date.now() - 24 * 60 * 60 * 1000),
    limit: 40,
  })
  const now = new Date()
  const ended =
    weekdayOf(now) === current.day &&
    now.getHours() * 60 + now.getMinutes() >= toMinutes(current.end)
  // A sitting already called off (an apology, a cancellation) is not offered.
  const off = new Set(store.options?.calledOff?.[current.id] ?? [])
  return all.filter((date) => !(date === today.value && ended) && !off.has(date))
})

const untilChoices = computed(() => sittings.value.filter((date) => date >= firstDate.value))

const chosenCount = computed(() =>
  span.value === 'one'
    ? 1
    : sittings.value.filter((date) => date >= firstDate.value && date <= lastDate.value).length,
)

/* ---- What can be asked for ------------------------------------------------------ */

const kinds = computed(() =>
  (store.options?.kinds ?? []).map((kind) => ({
    ...kind,
    key: [kind.category, kind.name_en, kind.name_ar].join('|'),
  })),
)
const chosenKind = computed(() => kinds.value.find((kind) => kind.key === kindKey.value) ?? null)
const featureChoices = computed(() => store.options?.features ?? [])
const familyTypes = computed(() =>
  Object.entries(store.options?.roomTypes ?? {})
    .filter(([, family]) => family === roomFamily.value)
    .map(([value]) => value),
)

function setFamily(family) {
  roomFamily.value = family
  roomType.value = ''
}

function toggleFeature(key) {
  features.value = features.value.includes(key)
    ? features.value.filter((value) => value !== key)
    : [...features.value, key]
}

function pickKind(kind) {
  kindKey.value = kind.key
  quantity.value = Math.min(Math.max(1, Number(quantity.value) || 1), kind.units)
}

/* ---- Checks ------------------------------------------------------------------------- */

const problem = computed(() => {
  if (!lecture.value) return t(`${KEY}.form.errors.lecture`)
  if (type.value === 'equipment') {
    if (!chosenKind.value) return t(`${KEY}.form.errors.kind`)
    const count = Number(quantity.value)
    if (!Number.isInteger(count) || count < 1 || count > chosenKind.value.units) {
      return t(`${KEY}.form.errors.quantity`, { count: chosenKind.value.units })
    }
  }
  if (type.value === 'other' && !item.value.trim()) return t(`${KEY}.form.errors.item`)
  if (type.value === 'room' && minSeats.value !== '' && !(Number(minSeats.value) >= 1)) {
    return t(`${KEY}.form.errors.seats`)
  }
  if (!firstDate.value || (span.value === 'series' && !lastDate.value)) {
    return t(`${KEY}.form.errors.when`)
  }
  if (!reason.value.trim()) return t(`${KEY}.form.errors.reason`)
  return ''
})

const shownProblem = computed(() => serverError.value || (attempted.value ? problem.value : ''))

function payload() {
  const kind = chosenKind.value
  return {
    schedule_session_id: lecture.value.id,
    request_type: type.value,
    first_date: firstDate.value,
    last_date: span.value === 'one' ? firstDate.value : lastDate.value,
    room_family: type.value === 'room' ? roomFamily.value || null : null,
    room_type: type.value === 'room' ? roomType.value || null : null,
    features: type.value === 'room' ? features.value : [],
    min_seats: type.value === 'room' && minSeats.value !== '' ? Number(minSeats.value) : null,
    equipment_category: type.value === 'equipment' ? kind?.category : null,
    equipment_name_ar: type.value === 'equipment' ? kind?.name_ar || null : null,
    equipment_name_en: type.value === 'equipment' ? kind?.name_en || null : null,
    quantity: type.value === 'equipment' ? Number(quantity.value) : null,
    item: type.value === 'other' ? item.value.trim() : null,
    reason: reason.value.trim(),
  }
}

async function submit() {
  attempted.value = true
  serverError.value = ''
  if (problem.value || saving.value) return
  saving.value = true
  try {
    const saved = props.editing
      ? await store.update(props.editing.id, payload())
      : await store.create(payload())
    toast.success(
      t(`${KEY}.toasts.${props.editing ? 'saved' : 'sent'}`, { reference: saved.reference }),
    )
    emit('saved', saved)
  } catch (error) {
    const { key, params } = resourceRequestError(error)
    serverError.value = t(key, params)
  } finally {
    saving.value = false
  }
}

/* ---- Opening ----------------------------------------------------------------------------- */

function fill() {
  const row = props.editing
  attempted.value = false
  serverError.value = ''
  shownDates.value = 6
  lectureFixed.value = Boolean(props.presetLecture || row)
  lectureId.value = `${row?.lecture?.session_id || props.presetLecture?.id || ''}`
  type.value = row?.request_type || 'room'
  roomFamily.value = row ? row.room_family || '' : 'lab'
  roomType.value = row?.room_type || ''
  features.value = [...(row?.features ?? [])]
  minSeats.value = row?.min_seats ?? ''
  kindKey.value = row?.equipment_category
    ? [row.equipment_category, row.equipment_name_en || '', row.equipment_name_ar || ''].join('|')
    : ''
  quantity.value = row?.quantity || 1
  item.value = row?.item || ''
  reason.value = row?.reason || ''
  span.value = row && row.first_date !== row.last_date ? 'series' : 'one'
  firstDate.value = row?.first_date || sittings.value[0] || ''
  lastDate.value = row?.last_date || sittings.value[Math.min(2, sittings.value.length - 1)] || ''
}

watch(
  () => props.open,
  async (isOpen) => {
    if (!isOpen) return
    fill()
    if (!store.options) {
      loadingOptions.value = true
      try {
        await store.loadOptions()
      } catch {
        serverError.value = t(`${KEY}.errors.options`)
      } finally {
        loadingOptions.value = false
      }
    }
  },
)

// The lecture chosen, first or instead of another, brings its own dates (and
// so do the called-off sittings, once read); a request being changed keeps
// the dates it has when the lecture holds them.
watch(sittings, () => {
  if (!props.open) return
  if (!sittings.value.includes(firstDate.value)) firstDate.value = sittings.value[0] || ''
  if (!sittings.value.includes(lastDate.value) || lastDate.value < firstDate.value) {
    const after = sittings.value.filter((date) => date >= firstDate.value)
    lastDate.value = after[Math.min(2, after.length - 1)] || firstDate.value
  }
})

watch(firstDate, (date) => {
  if (lastDate.value && lastDate.value < date) lastDate.value = date
})

watch(span, (value) => {
  if (value === 'series' && (!lastDate.value || lastDate.value <= firstDate.value)) {
    const after = sittings.value.filter((date) => date > firstDate.value)
    lastDate.value = after[Math.min(1, after.length - 1)] || firstDate.value
  }
})
</script>

<style scoped>
.rr {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.rr > * {
  flex: none;
}

.rr__group {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-width: 0;
  margin: 0;
  padding: 0;
  border: 0;
}

.rr__group--narrow {
  max-width: 220px;
}

.rr__label {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

/* ---- Tiles, chips, kinds ------------------------------------------------------------ */

.rr__types {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr));
  gap: 8px;
}

.tile {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 4px;
  padding: 12px 14px;
  border: 1px solid var(--ot-border);
  border-radius: 14px;
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  text-align: start;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.tile i {
  font-size: 18px;
  color: var(--ot-brand-500);
}

.tile b {
  font-size: var(--ot-t-sm);
}

.tile small {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-soft);
  line-height: var(--ot-lh-snug);
}

.tile:hover {
  transform: translateY(-2px);
  border-color: var(--ot-brand-500);
}

.tile.is-on {
  border-color: var(--ot-brand-500);
  background: color-mix(in srgb, var(--ot-brand-500) 7%, var(--ot-surface));
  box-shadow: 0 12px 22px -16px rgba(109, 94, 252, 0.7);
}

.rr__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 7px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease);
}

.chip:hover {
  border-color: var(--ot-brand-500);
}

.chip.is-on {
  border-color: transparent;
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
  box-shadow: 0 6px 14px -8px rgba(109, 94, 252, 0.8);
}

.chip--more {
  border-style: dashed;
  color: var(--ot-text-soft);
}

.rr__kinds {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 150px), 1fr));
  gap: 6px;
}

.kind {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 3px;
  min-width: 0;
  padding: 10px 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.kind i {
  font-size: 17px;
  color: var(--ot-text-muted);
}

.kind b {
  font-size: var(--ot-t-sm);
  overflow-wrap: anywhere;
}

.kind small {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-soft);
}

.kind:hover {
  border-color: var(--ot-brand-500);
}

.kind.is-on {
  border-color: var(--ot-brand-500);
  background: color-mix(in srgb, var(--ot-brand-500) 9%, var(--ot-surface));
}

.kind.is-on i {
  color: var(--ot-brand-500);
}

.tile:focus-visible,
.chip:focus-visible,
.kind:focus-visible,
.rr__switch button:focus-visible {
  outline: 2px solid var(--ot-brand-500);
  outline-offset: 2px;
}

/* ---- One sitting or several ---------------------------------------------------------- */

.rr__switch {
  display: inline-flex;
  align-self: flex-start;
  padding: 3px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
}

.rr__switch button {
  padding: 6px 14px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: transparent;
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  cursor: pointer;
}

.rr__switch button.is-on {
  background: var(--ot-surface);
  color: var(--ot-text);
  box-shadow: var(--ot-shadow-sm);
}

.rr__range {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
  gap: 8px 12px;
  align-items: end;
}

.rr__range-end {
  display: flex;
  flex-direction: column;
  gap: 5px;
  min-width: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.rr__count {
  grid-column: 1 / -1;
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-brand-700, #4a32cf);
}

/* ---- Fields ------------------------------------------------------------------------------ */

.rr__select {
  position: relative;
  display: flex;
  min-width: 0;
}

.rr__select--small {
  max-width: 280px;
}

.rr__select select {
  width: 100%;
  height: 44px;
  padding: 0 12px;
  padding-inline-end: 34px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-sm);
  appearance: none;
  text-overflow: ellipsis;
}

.rr__select i {
  position: absolute;
  inset-block-start: 50%;
  inset-inline-end: 12px;
  transform: translateY(-50%);
  font-size: 11px;
  color: var(--ot-text-muted);
  pointer-events: none;
}

.rr__input {
  width: 100%;
  height: 44px;
  box-sizing: border-box;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-sm);
}

.rr__area {
  height: auto;
  padding: 9px 12px;
  line-height: var(--ot-lh-base);
  resize: vertical;
}

.rr__input:focus,
.rr__select select:focus {
  outline: none;
  border-color: var(--ot-brand-500);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-brand-500) 18%, transparent);
}

.rr__none {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-soft);
}

.rr__spin {
  animation: ot-spin 0.9s linear infinite;
}

.rr__problem {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: #be123c;
}

.rr__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
  padding-top: 4px;
}

/* A phone zooms into any field under 16px. */
@media (max-width: 520px) {
  .rr__input,
  .rr__select select {
    font-size: 16px;
  }

  .rr__group--narrow {
    max-width: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .tile,
  .chip,
  .rr__spin {
    transition: none;
    animation: none;
  }
}
</style>
